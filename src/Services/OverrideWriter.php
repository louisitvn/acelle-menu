<?php

declare(strict_types=1);

namespace Acelle\Menu\Services;

use Acelle\Menu\Dto\OrderEdit;
use Acelle\Menu\Dto\OverrideEdit;
use Acelle\Menu\Exceptions\InvalidEdit;
use Acelle\Menu\Models\MenuCustomItem;
use Acelle\Menu\Models\MenuOverride;
use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\Exceptions\UnknownNavIcon;
use App\Services\Nav\NavIcons;
use App\Services\Nav\NavSurface;
use App\Services\Nav\NavTree;
use Illuminate\Support\Facades\DB;

/**
 * The write side for edits to nodes that already exist.
 *
 * Its whole job is to make sure a STORED ROW CAN NEVER MAKE THE APPLIER THROW
 * AT RENDER. Every invariant NavTree enforces at render is enforced here, at
 * the write, where the admin is standing and can be told what is wrong — so the
 * render path is left with only one failure mode it cannot prevent, the target
 * key disappearing under it, which is the one it handles by marking the row and
 * carrying on.
 *
 * These are the LAST line, behind the FormRequest rules. Reaching one means the
 * form and this class disagree, which is a defect in this plugin; the exception
 * says so rather than being formatted as ordinary user error.
 */
final class OverrideWriter
{
    public function __construct(private readonly MenuCatalogReader $reader)
    {
    }

    /**
     * Upsert one node's override, or delete it when the edit leaves nothing
     * behind.
     *
     * Returns null for the delete case, which is not "nothing happened": it is
     * the node going back to exactly what core or its owning plugin declares.
     * An untouched node stores no row at all (design §8.4 point 4), and a reset
     * that left an all-neutral row behind would break that promise silently.
     */
    public function apply(OverrideEdit $edit, int $actorUserId): ?MenuOverride
    {
        $this->assertLabelsStorable($edit);
        $this->assertMoveStorable($edit);
        $this->assertIconStorable($edit);
        $this->assertActiveStorable($edit);

        $row = $this->findRow($edit->surface, $edit->key);

        if ($row === null) {
            $row = new MenuOverride([
                'surface'  => $edit->surface->value,
                'key'      => $edit->key,
                'is_group' => $edit->isGroup,
            ]);
        }

        // Re-stated from the catalog on every edit, never trusted from the row:
        // a row created by a "Save order" knows only that it was in a group or
        // top-level scope, and `is_group` drives which core primitive the
        // applier reaches for.
        $row->is_group = $edit->isGroup;

        $row->is_hidden       = $edit->hidden;
        $row->label_override  = $edit->labels;
        $row->moved_to_group  = $edit->movedToGroup;
        $row->icon_override   = $edit->icon;
        $row->active_override = $edit->active;

        if ($row->isInert()) {
            if ($row->exists) {
                $row->delete();
            }

            return null;
        }

        $row->updated_by_user_id = $actorUserId;
        $row->save();

        return $row;
    }

    /**
     * Rewrite the stored order of one scope: the groups, or the items of one
     * group.
     *
     * Positions are rewritten DENSELY over exactly the keys the admin listed,
     * and every other row in the same scope has its position cleared. Storing
     * only the listed keys is what makes an upgrade that adds a menu item
     * harmless — NavTree::reorder() is partial-order-with-append, so the
     * newcomer appends to its group instead of vanishing or forcing a stored-row
     * migration.
     *
     * @return int rows written
     */
    public function reorder(OrderEdit $edit, int $actorUserId): int
    {
        $scope = $this->reader->scopeKeys($edit->surface, $edit->groupKey, app()->getLocale());

        $seen = [];

        foreach ($edit->orderedKeys as $key) {
            if (array_key_exists($key, $seen)) {
                // Listing a key twice has no defined meaning, and picking one of
                // the two positions would be a choice made silently on the
                // admin's behalf. NavTree::reorder() refuses it for the same
                // reason; refusing here keeps the refusal in front of the admin.
                throw InvalidEdit::duplicateKey($key);
            }

            if (!in_array($key, $scope, true)) {
                throw InvalidEdit::unknownNode($edit->surface->value, $key);
            }

            $seen[$key] = true;
        }

        $written  = 0;
        $position = array_flip($edit->orderedKeys);

        // Every stored row in this scope, whether or not the submission mentions
        // it: a key the admin dragged OUT of an explicit position must lose it,
        // or it would keep asserting an order nobody asked for any more.
        foreach ($this->rowsInScope($edit->surface, $scope) as $key => $row) {
            $wanted = array_key_exists($key, $position) ? (int) $position[$key] : null;

            if ($row->position === $wanted) {
                continue;
            }

            $row->position           = $wanted;
            $row->updated_by_user_id = $actorUserId;

            if ($row->isInert()) {
                if ($row->exists) {
                    $row->delete();
                    $written++;
                }

                continue;
            }

            $row->save();
            $written++;
        }

        return $written;
    }

    /**
     * Rewrite several scopes at once — every order the admin changed on the page,
     * saved by its one Save order button (BatchOrderRequest).
     *
     * ALL OR NOTHING. Each scope is reorder() above, inside one transaction: a
     * scope that throws (InvalidEdit) rolls back the ones already written, so the
     * menu never shows half of what the admin arranged.
     *
     * @param  list<OrderEdit> $edits
     * @return int rows written, over every scope
     */
    public function reorderMany(array $edits, int $actorUserId): int
    {
        return DB::transaction(function () use ($edits, $actorUserId): int {
            $written = 0;

            foreach ($edits as $edit) {
                $written += $this->reorder($edit, $actorUserId);
            }

            return $written;
        });
    }

    /**
     * Delete the override row: every stored decision about this node goes,
     * INCLUDING its position.
     *
     * "Back to exactly what the application declares" is true of the node in
     * isolation and NOT of where it lands, and the strings say so rather than
     * promising otherwise. NavTree::reorderPartial() is partial-order-with-append
     * — listed keys first in the order given, everything else after in declared
     * order — so in a section the admin has reordered, this node is now the only
     * sibling with no stored position and renders LAST. Reproduced: with all five
     * `audience.*` items positioned 0-4, resetting `audience.segments` alone moved
     * it from third to last.
     *
     * NOT REPAIRED BY TOUCHING THE SIBLINGS. Nulling the other rows' positions
     * would make "reset one entry" silently discard the whole section's order,
     * which is a far larger surprise than the one it fixes, and it would rewrite
     * rows the admin did not select. `confirm.reset` and `form.reset_help` state
     * the consequence instead; the admin re-drags the section if they want it
     * back, which is the same one gesture either way.
     */
    public function reset(NavSurface $surface, string $key): void
    {
        $row = $this->findRow($surface, $key);

        if ($row === null || !$row->exists) {
            // Nothing stored for this node. Not an error — "reset" on an
            // untouched node is a no-op by definition, and the admin's intent is
            // satisfied either way.
            return;
        }

        $row->delete();
    }

    /**
     * Orphan repair: move a stored customisation onto a different node.
     *
     * The admin's decision, never the plugin's — nothing here auto-heals. The
     * mark is cleared as part of the move because the row is, from this moment,
     * about a node that exists.
     */
    public function migrateKey(NavSurface $surface, string $from, string $to, int $actorUserId): MenuOverride
    {
        $row = $this->findRow($surface, $from);

        if ($row === null || !$row->exists) {
            throw InvalidEdit::unknownNode($surface->value, $from);
        }

        if (!SurfaceNodes::known($surface, $to) && $this->customRow($surface, $to) === null) {
            throw InvalidEdit::unknownNode($surface->value, $to);
        }

        $existing = $this->findRow($surface, $to);

        if ($existing !== null && $existing->exists && (int) $existing->id !== (int) $row->id) {
            throw InvalidEdit::keyAlreadyCustomised($to);
        }

        $isGroup = SurfaceNodes::isGroup($surface, $to);

        if ($isGroup === null) {
            // The surface does not declare $to and the guard above let it
            // through, so it is one of this plugin's own custom entries that is currently
            // DISABLED: stored, but contributing to no tree. Its own row is then
            // the only authority on whether it is a section.
            $custom = $this->customRow($surface, $to);

            if ($custom === null) {
                throw InvalidEdit::unknownNode($surface->value, $to);
            }

            $isGroup = (bool) $custom->is_group;
        }

        $row->key                  = $to;
        $row->is_group             = $isGroup;
        $row->missing_since        = null;
        $row->missing_reason       = null;
        $row->updated_by_user_id   = $actorUserId;
        $row->save();

        return $row;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Guards
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * The map must be storable AS A MAP; which keys it carries is not this
     * method's question.
     *
     * A key here is either a locale code or LabelMap::EVERY_LANGUAGE ('*'), and
     * both are stored the same way — NavTree::relabelLiteral() accepts any
     * non-empty string key, so nothing about '*' needs special handling on the
     * way to the column. Whether a key names a language this installation has
     * enabled is UpdateNodeRequest's question, asked where the admin can be told
     * which box is wrong.
     *
     * What IS refused here is the shape core refuses: a map that is empty, or
     * one holding a blank value. Both would make relabelLiteral() throw on every
     * render, which rolls back the entire Menu Manager contribution.
     */
    private function assertLabelsStorable(OverrideEdit $edit): void
    {
        if ($edit->labels === null) {
            return;   // not renamed — the state of nearly every node
        }

        if ($edit->labels === []) {
            throw InvalidEdit::emptyLabelOverride($edit->key);
        }

        foreach ($edit->labels as $key => $label) {
            if (!is_string($key) || $key === '' || $label === '') {
                throw InvalidEdit::emptyLabelOverride($edit->key);
            }
        }
    }

    private function assertMoveStorable(OverrideEdit $edit): void
    {
        if ($edit->movedToGroup === null) {
            return;
        }

        if ($edit->isGroup) {
            throw InvalidEdit::groupCannotMove($edit->key);
        }

        // The destination must be a GROUP in the tree the applier will move
        // within — not merely a declared key, or the move would throw
        // UnknownNavKey on every render and the item would never arrive.
        if (SurfaceNodes::isGroup($edit->surface, $edit->movedToGroup) !== true) {
            throw InvalidEdit::unknownAnchor($edit->movedToGroup);
        }

        // CORE'S rule, asked of core. This plugin used to re-implement the
        // prefix invariant here — a copy of NavTree::assertItemKeyShape()'s
        // regex and substr, called from the writer AND the applier AND the
        // attention panel, because NavTree::move() built the illegal tree
        // happily and let NavBuilder refuse it one layer later. W1.1 gave the
        // rule a public home (itemKeyFitsGroup) and made move() itself refuse,
        // so the copy is gone and there is exactly one place the rule lives.
        if (!NavTree::itemKeyFitsGroup($edit->key, $edit->movedToGroup)) {
            throw InvalidEdit::coreItemCannotChangeGroup($edit->key, $edit->movedToGroup);
        }
    }

    private function assertIconStorable(OverrideEdit $edit): void
    {
        if ($edit->icon === null) {
            return;
        }

        try {
            NavIcons::assertRenderable($edit->icon, $edit->key);
        } catch (UnknownNavIcon $e) {
            // The one failure mode absorbed here, and it is absorbed into a
            // refusal rather than swallowed: an admin typed an icon name that
            // renders as neither a bespoke SVG nor a Material ligature. Core's
            // own sentence is carried through because it names the value.
            throw InvalidEdit::refusedByCore($edit->key, $e->getMessage());
        }
    }

    private function assertActiveStorable(OverrideEdit $edit): void
    {
        if ($edit->active === null) {
            return;
        }

        if ($edit->isGroup) {
            throw InvalidEdit::refusedByCore(
                $edit->key,
                'a section declares no highlight patterns at all, so there is nothing to set.',
            );
        }

        if ($edit->active === []) {
            throw InvalidEdit::emptyActivePatterns($edit->key);
        }

        $editable = SurfaceNodes::activeEditable($edit->surface, $edit->key);

        if ($editable === null) {
            // The baseline does not declare this key. Either it is one of this
            // plugin's own custom items — whose patterns are ours to set — or it
            // is a key nothing declares, which is not editable because it is not
            // there.
            if ($this->customRow($edit->surface, $edit->key) === null) {
                throw InvalidEdit::unknownNode($edit->surface->value, $edit->key);
            }

            return;
        }

        if (!$editable) {
            throw InvalidEdit::coreActiveIsReadOnly($edit->key);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Row lookup
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * The row for $key, whether it is stored under $key or under a key core has
     * since renamed to $key.
     *
     * Matching only on the exact string would let an admin editing a renamed
     * node create a SECOND row for the same node; the applier would then find
     * two rows resolving to one key, refuse the later one and put a duplicate
     * on the attention panel — over an edit the admin had every right to make.
     */
    private function findRow(NavSurface $surface, string $key): ?MenuOverride
    {
        $exact = MenuOverride::where('surface', $surface->value)->where('key', $key)->first();

        if ($exact !== null) {
            return $exact;
        }

        /** @var list<MenuOverride> $rows */
        $rows = MenuOverride::where('surface', $surface->value)->orderBy('id')->get()->all();

        foreach ($rows as $row) {
            if ($this->reader->canonicalKey($surface, (string) $row->key) === $key) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Every stored row whose node is in $scope, keyed by the node's CURRENT key.
     *
     * @param  list<string> $scope
     * @return array<string, MenuOverride>
     */
    private function rowsInScope(NavSurface $surface, array $scope): array
    {
        $inScope = [];

        /** @var list<MenuOverride> $rows */
        $rows = MenuOverride::where('surface', $surface->value)->orderBy('id')->get()->all();

        foreach ($rows as $row) {
            $stored = (string) $row->key;

            $current = in_array($stored, $scope, true)
                ? $stored
                : $this->reader->canonicalKey($surface, $stored);

            if ($current === null || !in_array($current, $scope, true)) {
                continue;
            }

            $inScope[$current] = $row;
        }

        // Keys the admin ordered that have no row yet get one, because a
        // position IS an override.
        foreach ($scope as $key) {
            if (!array_key_exists($key, $inScope)) {
                $inScope[$key] = new MenuOverride([
                    'surface'  => $surface->value,
                    'key'      => $key,
                    'is_group' => SurfaceNodes::isGroup($surface, $key)
                        // The surface does not declare a key that came out of
                        // scopeKeys(), which reads that same surface. A
                        // contradiction, not a state: refusing is the only
                        // honest answer, and it happens before anything is
                        // written.
                        ?? throw InvalidEdit::unknownNode($surface->value, $key),
                ]);
            }
        }

        return $inScope;
    }

    /**
     * The custom-entry row for $key, if this plugin stores one.
     *
     * Not the same question as "is it in a tree": a DISABLED custom entry is
     * stored and contributes to neither tree, and it is still a legitimate
     * target for an edit or a migration.
     */
    private function customRow(NavSurface $surface, string $key): ?MenuCustomItem
    {
        return MenuCustomItem::where('surface', $surface->value)->where('key', $key)->first();
    }
}
