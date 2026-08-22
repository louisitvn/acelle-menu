<?php

declare(strict_types=1);

namespace Acelle\Menu\Services;

use Acelle\Menu\Dto\CustomItemDraft;
use Acelle\Menu\Exceptions\InvalidEdit;
use Acelle\Menu\Models\MenuCustomItem;
use Acelle\Menu\Models\MenuOverride;
use Acelle\Menu\Nav\OverrideApplier;
use Acelle\Menu\Nav\Placement;
use Acelle\Menu\Support\LabelMap;
use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\Exceptions\NavContributionException;
use App\Services\Nav\NavIcons;
use App\Services\Nav\NavKey;
use App\Services\Nav\NavSurface;
use App\Services\Nav\NavUrl;

/**
 * The write side for nodes the administrator invents.
 *
 * EVERY POLICY CALL HERE IS CORE'S. Key shape and namespace ownership
 * (NavKey), icon renderability (NavIcons), URL safety (NavUrl) — none of them
 * is reimplemented, re-approximated or relaxed, because a second copy of a
 * safety rule is a second copy that drifts. What this class adds is the
 * timing: it applies them at the WRITE, so the admin is told which field is
 * wrong while they are looking at it, instead of the item silently failing to
 * appear on every customer page afterwards.
 */
final class CustomItemWriter
{
    public function create(CustomItemDraft $draft, int $actorUserId): MenuCustomItem
    {
        $key       = MenuCustomItem::keyForSlug($draft->slug);
        $placement = $draft->placement;

        $this->assertKeyOwned($key, $draft->isGroup);
        $this->assertKeyFree($draft->surface, $key);
        $this->assertBodyStorable($draft, $key);

        $anchor = $this->assertAnchorStorable($draft, $placement, $key);

        $row = new MenuCustomItem([
            'surface'         => $draft->surface->value,
            'key'             => $key,
            'is_group'        => $draft->isGroup,
            'placement'       => $placement->value,
            'anchor_key'      => $anchor,
            'label'           => $draft->labels,
            'icon'            => $draft->icon,
            'url_kind'        => $draft->urlKind,
            'url_value'       => $draft->urlValue,
            'target'          => $draft->target,
            'active_patterns' => $draft->activePatterns,
            'enabled'         => $draft->enabled,
            // NULL: the anchor resolved a moment ago, when assertAnchorStorable
            // asked the live tree. It is not "unknown", it is "not missing".
            'anchor_missing_since' => null,
            'created_by_user_id'   => $actorUserId,
        ]);

        $row->save();

        // The tree the existence oracles answer from now contains this node.
        // Leaving the memo in place would let a second create in the same
        // request anchor to a node it cannot see, or claim a key this one just
        // took.
        SurfaceNodes::flush();

        return $row;
    }

    /**
     * The KEY IS IMMUTABLE. It is the identity every stored override, every
     * fault row and every anchor points at, so renaming it would orphan all of
     * them at once — which is exactly the failure mode the whole design exists
     * to avoid. The form says so ("It never changes"); this refuses it.
     */
    public function update(MenuCustomItem $row, CustomItemDraft $draft, int $actorUserId): MenuCustomItem
    {
        $key = (string) $row->key;

        if (MenuCustomItem::keyForSlug($draft->slug) !== $key) {
            throw InvalidEdit::refusedByCore(
                $key,
                'the identifier of a menu node cannot be changed once it exists, because stored '
                . 'customisations and other items point at it. Delete it and create a new one.',
            );
        }

        if ((bool) $row->is_group !== $draft->isGroup) {
            throw InvalidEdit::refusedByCore(
                $key,
                'a section cannot become an item, or an item a section: the two carry different '
                . 'fields entirely. Delete it and create the other kind.',
            );
        }

        $placement = $draft->placement;

        $this->assertBodyStorable($draft, $key);

        $anchor = $this->assertAnchorStorable($draft, $placement, $key);

        $row->placement       = $placement->value;
        $row->anchor_key      = $anchor;
        $row->label           = $draft->labels;
        $row->icon            = $draft->icon;
        $row->url_kind        = $draft->urlKind;
        $row->url_value       = $draft->urlValue;
        $row->target          = $draft->target;
        $row->active_patterns = $draft->activePatterns;
        $row->enabled         = $draft->enabled;

        // The anchor was just re-checked against the live tree, so whatever the
        // last render concluded about it is out of date. Clearing it is the
        // whole point of the "choose a new position" repair.
        $row->anchor_missing_since = null;

        $row->save();

        SurfaceNodes::flush();

        return $row;
    }

    /**
     * Delete the node AND the override row decorating it.
     *
     * Leaving the override behind would strand a row pointing at a key nothing
     * declares — the plugin would then report, on every render, an orphan it
     * created itself.
     */
    public function delete(MenuCustomItem $row): void
    {
        MenuOverride::where('surface', $row->surface)->where('key', $row->key)->delete();

        $row->delete();

        SurfaceNodes::flush();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Guards
    // ─────────────────────────────────────────────────────────────────────────

    private function assertKeyOwned(string $key, bool $isGroup): void
    {
        try {
            // Core decides whether this plugin may write this key at all. The
            // slug rule in the form produces keys that pass; this is the check
            // that makes that true rather than assumed.
            NavKey::assertOwned($key, OverrideApplier::SLUG, $isGroup);
        } catch (NavContributionException $e) {
            // Both concrete failures — a key shape core does not accept
            // (MalformedNavNode) and a namespace this plugin does not own
            // (ForeignNavNamespace) — are admin input, not a contribution fault:
            // nothing has been contributed yet. Core's own sentence is carried
            // through because it names the offending value.
            throw InvalidEdit::refusedByCore($key, $e->getMessage());
        }
    }

    private function assertKeyFree(NavSurface $surface, string $key): void
    {
        if (MenuCustomItem::where('key', $key)->exists()) {
            throw InvalidEdit::duplicateKey($key);
        }

        if (SurfaceNodes::known($surface, $key)) {
            // Core refuses a colliding key with DuplicateNavKey at insert time,
            // and that refusal would arrive as a rolled-back contribution on a
            // customer page rather than as a message on this form.
            throw InvalidEdit::duplicateKey($key);
        }
    }

    private function assertBodyStorable(CustomItemDraft $draft, string $key): void
    {
        if ($draft->labels === []) {
            throw InvalidEdit::emptyLabelOverride($key);
        }

        foreach ($draft->labels as $labelKey => $label) {
            if (!is_string($labelKey) || $labelKey === '' || $label === '') {
                throw InvalidEdit::emptyLabelOverride($key);
            }
        }

        // A node the admin invents has no built-in wording behind it, so the
        // shared entry is what every language they did not name falls back to.
        // Without it the node renders FALLBACK_LABEL_KEY — "Untitled menu entry"
        // — in each of those languages, which is an honest description of a
        // state nobody means to create. The form requires the box; this is the
        // line behind it.
        if (LabelMap::shared($draft->labels) === null) {
            throw InvalidEdit::missingSharedLabel($key);
        }

        if ($draft->isGroup) {
            // A section declares no icon, no URL and no highlight patterns —
            // CustomItemDraft::group() already leaves all three null, so there
            // is nothing further to check.
            return;
        }

        if ($draft->icon === null) {
            throw InvalidEdit::refusedByCore($key, 'an item needs an icon.');
        }

        try {
            NavIcons::assertRenderable($draft->icon, $key);
        } catch (NavContributionException $e) {
            throw InvalidEdit::refusedByCore($key, $e->getMessage());
        }

        if ($draft->urlValue === null || $draft->urlValue === '') {
            throw InvalidEdit::refusedByCore($key, 'an item needs an address to link to.');
        }

        try {
            NavUrl::assertSafe($draft->urlValue, $key);
        } catch (NavContributionException $e) {
            throw InvalidEdit::refusedByCore($key, $e->getMessage());
        }

        if ($draft->activePatterns === null || $draft->activePatterns === []) {
            throw InvalidEdit::emptyActivePatterns($key);
        }
    }

    /**
     * @return string the anchor to store — '' when the placement anchors to nothing
     */
    private function assertAnchorStorable(CustomItemDraft $draft, Placement $placement, string $key): string
    {
        // A SECTION placed at either END of the menu anchors to nothing at all,
        // and '' is how that is spelled — not NULL, so two identical anchors
        // cannot differ by how the caller wrote the absence.
        //
        // Prepend belongs here as of W1.1. It reached this method for the first
        // time when the "core ships no prependGroup()" refusal was deleted, fell
        // through to the `$anchor === ''` guard below and 500ed the store route
        // with "Refusing to attach to ''" — the form submits no anchor for it,
        // correctly, because NavTree::prependGroup() takes none. appendGroup()
        // and prependGroup() are exact mirrors and are treated as such.
        if ($draft->isGroup && ($placement === Placement::Append || $placement === Placement::Prepend)) {
            return '';
        }

        $anchor = $draft->anchorKey;

        if ($anchor === '') {
            throw InvalidEdit::unknownAnchor($anchor);
        }

        if ($placement->anchorsToSibling()) {
            // A group is placed next to a group and an item next to an item;
            // core's insertGroupAfter throws UnknownNavKey when the anchor
            // resolves to the wrong kind, which on a customer page costs the
            // whole node.
            $isGroup = SurfaceNodes::isGroup($draft->surface, $anchor);

            if ($isGroup === null || $isGroup !== $draft->isGroup) {
                throw InvalidEdit::unknownAnchor($anchor);
            }

            return $anchor;
        }

        // append / prepend put an ITEM inside a group, so the anchor must be one.
        if (SurfaceNodes::isGroup($draft->surface, $anchor) !== true) {
            throw InvalidEdit::unknownAnchor($anchor);
        }

        return $anchor;
    }
}
