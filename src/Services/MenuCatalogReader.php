<?php

declare(strict_types=1);

namespace Acelle\Menu\Services;

use Acelle\Menu\Dto\AttentionKind;
use Acelle\Menu\Dto\AttentionRow;
use Acelle\Menu\Dto\ManagerRow;
use Acelle\Menu\Dto\ManagerView;
use Acelle\Menu\Exceptions\InvalidEdit;
use Acelle\Menu\Models\MenuCustomItem;
use Acelle\Menu\Models\MenuOverride;
use Acelle\Menu\Nav\OverrideApplier;
use Acelle\Menu\Support\StoredShape;
use Acelle\Menu\Support\SurfaceNodes;
use App\Model\NavFault;
use App\Services\Nav\NavCatalog;
use App\Services\Nav\NavFaults;
use App\Services\Nav\NavSurface;
use App\Services\Nav\NavTree;

/**
 * The read side: what the Manager UI draws, assembled from core's catalog and
 * this plugin's tables.
 *
 * ONE CATALOG READ. It used to be two, and the second was not an optimisation
 * mistake: `NavTree::hide()` DELETED the node, so the applied catalog could not
 * show anything any contributor had hidden, and a Manager UI built on it alone
 * could not list — let alone reverse — even the administrator's own hides. This
 * class therefore read the catalog again with the applier suspended and WOVE the
 * two orders back together, guessing each missing node's neighbourhood from the
 * baseline so an un-hidden node would reappear where it belonged.
 *
 * W1.1 deleted the reason. `hide()` now TOMBSTONES: the node stays in the tree
 * in its own position, and `CatalogRow.hidden_by` names every contributor that
 * hid it, in chain order. So one read carries the whole answer — the order is
 * already right, the attribution is already there, and un-hiding is a real
 * stored instruction rather than "stop storing a hide". The baseline read, its
 * memo, the weave, the double `order()` pass and the union vocabulary in
 * Support\SurfaceNodes went out together.
 *
 * @phpstan-type CatalogRow array{
 *     is_group:bool, parent_key:string|null, group_key:string, key:string,
 *     label_key:string|null, label_preview:string|null, icon:string|null,
 *     gate:string|null, active:list<string>, source:string,
 *     renamed:bool, editable_active:bool, hidden_by:list<string>,
 *     former_keys:list<string>, pin:'bottom'|null, danger:bool
 * }
 */
final class MenuCatalogReader
{
    /** @var array<string, list<CatalogRow>> "{surface}|{locale}" => rows */
    private array $catalogMemo = [];

    public function view(NavSurface $surface, string $locale): ManagerView
    {
        $catalog = $this->catalogRows($surface, $locale);
        $byKey   = $this->index($catalog);

        /** @var list<MenuOverride> $overrides */
        $overrides = MenuOverride::where('surface', $surface->value)->orderBy('id')->get()->all();

        /** @var list<MenuCustomItem> $customs */
        $customs = MenuCustomItem::where('surface', $surface->value)->orderBy('id')->get()->all();

        $overrideByKey = $this->overridesByCanonicalKey($surface, $overrides, $byKey);

        return new ManagerView(
            $surface,
            $locale,
            $this->rows($catalog, $overrideByKey, $customs, $locale),
            $this->attention($surface, $overrides, $customs, $byKey),
            NavFault::unresolved(),
            NavFaults::openCount(),
            $this->liveKeys($surface, $locale),
        );
    }

    /**
     * Every key this surface declares — hidden nodes included, because the point
     * of the "Migrate to…" select is to move a customisation onto a node that
     * may itself be hidden. Since W1.1 that costs nothing extra: a tombstoned
     * node is a catalog row like any other.
     *
     * Read off the catalog this class has already built rather than off
     * SurfaceNodes' tree: the key set is the same either way, and going through
     * the memo keeps a Manager page at ONE menu build.
     *
     * @param  string|null $locale which memo bucket to read. The key set does not
     *                             depend on it; only the cached rows do.
     * @return list<string>
     */
    public function liveKeys(NavSurface $surface, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        $keys = [];

        foreach ($this->catalogRows($surface, $locale) as $row) {
            $keys[] = $row['key'];
        }

        return array_values(array_unique($keys));
    }

    /**
     * The keys one "Save order" submission may legitimately position: the
     * groups when $groupKey is null, otherwise the items of that group.
     *
     * A hidden item is in scope, deliberately: it holds its position while it is
     * tombstoned, and that position is what it comes back to. Excluding it would
     * strand its stored position and let it reassert itself the day the admin
     * un-hides it.
     *
     * @return list<string>
     */
    public function scopeKeys(NavSurface $surface, ?string $groupKey, string $locale): array
    {
        $keys = [];

        foreach ($this->view($surface, $locale)->rows as $row) {
            if ($groupKey === null) {
                if ($row->isGroup) {
                    $keys[] = $row->key;
                }

                continue;
            }

            if (!$row->isGroup && $row->groupKey === $groupKey) {
                $keys[] = $row->key;
            }
        }

        return $keys;
    }

    /**
     * Resolve a stored key against what the application declares.
     *
     * Three answers, and the caller must handle all three: the key itself (it
     * is current), a different key (it resolved through a `former_keys` alias
     * and the stored row should be rewritten), or null (nothing answers to it).
     */
    public function canonicalKey(NavSurface $surface, string $key): ?string
    {
        // asContributor so the DEPRECATED_ANCHOR fault canonicalKey files when
        // the answer comes through an alias names THIS plugin — the caller
        // holding the stale key — instead of 'unstamped'.
        return NavTree::asContributor(
            OverrideApplier::SLUG,
            static fn (): ?string => SurfaceNodes::canonical($surface, $key),
        );
    }

    /**
     * The administrator's stored edits to one node, if there are any.
     *
     * The edit FORM needs what was stored, which is a different question from
     * what the menu currently RENDERS: a per-locale label the admin typed for a
     * language they are not looking at, an icon override, a move — none of which
     * a ManagerRow carries, because a row describes the node as it appears and
     * these describe the edit. null = nothing stored, which is the state of
     * every untouched node and is why the form opens with empty fields rather
     * than with the declared values pre-filled (§8.4 point 4: an untouched node
     * stores nothing, and the form must not quietly start storing it).
     *
     * Alias-aware for the same reason the applier is: a row written before a
     * core rename still spells the old key.
     */
    public function storedOverride(NavSurface $surface, string $key): ?MenuOverride
    {
        /** @var list<MenuOverride> $rows */
        $rows = MenuOverride::where('surface', $surface->value)->orderBy('id')->get()->all();

        foreach ($rows as $row) {
            if ((string) $row->key === $key) {
                return $row;
            }
        }

        foreach ($rows as $row) {
            if ($this->canonicalKey($surface, (string) $row->key) === $key) {
                return $row;
            }
        }

        return null;
    }

    /** Drop the per-instance catalog memo. For tests that write and re-read in one process. */
    public function flush(): void
    {
        $this->catalogMemo = [];
        SurfaceNodes::flush();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // The read
    // ─────────────────────────────────────────────────────────────────────────

    /** @return list<CatalogRow> */
    private function catalogRows(NavSurface $surface, string $locale): array
    {
        $memoKey = $surface->value . '|' . $locale;

        if (!array_key_exists($memoKey, $this->catalogMemo)) {
            /** @var list<CatalogRow> $rows */
            $rows                        = NavCatalog::forManager($surface, $locale)['rows'];
            $this->catalogMemo[$memoKey] = $rows;
        }

        return $this->catalogMemo[$memoKey];
    }

    /**
     * @param  list<CatalogRow> $rows
     * @return array<string, CatalogRow>
     */
    private function index(array $rows): array
    {
        $index = [];

        foreach ($rows as $row) {
            $index[$row['key']] = $row;
        }

        return $index;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Catalog rows → Manager rows
    //
    // A straight walk. The catalog is already in the customer's order, already
    // holds every hidden node in its own position, and already names who hid it
    // — so there is nothing to reconstruct and nothing to guess.
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<CatalogRow>            $catalog
     * @param  array<string, MenuOverride> $overrideByKey
     * @param  list<MenuCustomItem>        $customs
     * @return list<ManagerRow>
     */
    private function rows(array $catalog, array $overrideByKey, array $customs, string $locale): array
    {
        $customByKey = [];

        foreach ($customs as $custom) {
            $customByKey[(string) $custom->key] = $custom;
        }

        $out = [];

        // Whether the section currently being walked is tombstoned. The catalog
        // arrives group-row-then-its-item-rows (the shape _tree.blade.php also
        // relies on), so the group's answer is always known before its items.
        //
        // DERIVED HERE, NOT READ OFF THE ITEM. Core does not stamp the children
        // of a hidden group, and it is right not to: a stamp would be a hide of
        // its own and would leave the items behind when the group came back.
        // But NavRenderer skips a tombstoned group BEFORE it looks at any item,
        // so those items do not render — and without deriving it, the Manager
        // drew each of them with its own gate sentence ("Always visible") while
        // the customer saw none of them.
        $sectionHidden = false;

        foreach ($catalog as $row) {
            if ($row['is_group']) {
                $sectionHidden = $row['hidden_by'] !== [];
            }

            $out[] = $this->managerRow(
                $row,
                $overrideByKey,
                $customByKey,
                $locale,
                // A group is never "in" a hidden section: its own hide IS the
                // section's, and reporting both would print the state twice.
                inHiddenSection: !$row['is_group'] && $sectionHidden,
            );
        }

        return $out;
    }

    /**
     * @param  CatalogRow                    $row
     * @param  array<string, MenuOverride>   $overrideByKey
     * @param  array<string, MenuCustomItem> $customByKey
     */
    private function managerRow(
        array $row,
        array $overrideByKey,
        array $customByKey,
        string $locale,
        bool $inHiddenSection = false,
    ): ManagerRow {
        $key = $row['key'];

        $override = $overrideByKey[$key] ?? null;
        $custom   = $customByKey[$key] ?? null;

        /** @var list<string> $hiddenBy every contributor that tombstoned this node, chain order */
        $hiddenBy = $row['hidden_by'];

        $labels = $override === null ? null : $override->label_override;

        return new ManagerRow(
            isGroup: $row['is_group'],
            key: $key,
            parentKey: $row['parent_key'],
            groupKey: $row['group_key'],
            labelKey: $row['label_key'],
            // The wording with no override of ours on it. For a node the admin
            // renamed, this is the "Originally: …" line; for everything else it
            // equals the effective label and the UI does not print it twice.
            declaredLabel: $row['label_key'] === null ? null : (string) trans($row['label_key'], [], $locale),
            // Recomputed rather than taken straight from label_preview: the
            // stored map is the authority on what the admin typed for THIS
            // locale, and effectiveLabel() refuses a corrupt entry rather than
            // letting it reach the page as an array.
            effectiveLabel: $this->effectiveLabel($row, $labels, $locale),
            icon: $row['icon'],
            gateSentence: $row['gate'],
            active: $row['active'],
            source: $row['source'],
            editableActive: $row['editable_active'],
            // Straight off the tombstone, in chain order. Nothing is derived
            // from "present in one tree and absent from another" any more, so a
            // hide is attributed to whoever actually made it — this plugin
            // included, which is how the admin's own hide is told apart from a
            // plugin's without consulting the stored row at all.
            hiddenBy: $hiddenBy,
            renamed: $labels !== null,
            moved: $override !== null && $override->moved_to_group !== null,
            isCustom: $custom !== null,
            deprecatedKey: $override !== null && (string) $override->key !== $key,
            overrideId: $override === null ? null : (int) $override->id,
            customItemId: $custom === null ? null : (int) $custom->id,
            inHiddenSection: $inHiddenSection,
        );
    }

    /**
     * @param CatalogRow $row
     * @param array<string, mixed>|null $labels the STORED map, deliberately typed
     *        as mixed values: the column promises locale => text and a
     *        hand-edited row does not have to keep that promise
     */
    private function effectiveLabel(array $row, ?array $labels, string $locale): ?string
    {
        if ($labels !== null && array_key_exists($locale, $labels)) {
            $label = $labels[$locale];

            // is_string, because `label_override` is an Eloquent `array` cast
            // over a JSON column and a row hand-edited in the database can hold
            // anything — `{"en":{"nested":"oops"}}` returned an ARRAY here and
            // crashed this page with a TypeError while the customer sidebar
            // carried on refusing the row correctly. The page that repairs a
            // corrupt row must not be the one thing the corrupt row kills.
            //
            // Falling through is NOT the silent fallback this project forbids:
            // attention() lists exactly these rows as
            // AttentionKind::CorruptOverride, naming the row and offering to
            // delete it, and the applier records a durable fault for the same
            // row on every render.
            if (is_string($label)) {
                return $label;
            }
        }

        // No override in THIS locale falls through to the declared wording,
        // never to another locale's override — the same rule
        // NavTree::relabelLiteral() and NavCatalog::preview() follow.
        return $row['label_preview'];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Stored rows vs what the application declares
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Index the stored overrides by the key they name TODAY.
     *
     * A row written before a core rename still spells the old key; core resolves
     * it through `former_keys` on every operation, so the Manager has to resolve
     * it the same way or it would draw the row as orphaned while the customer's
     * menu happily applies it.
     *
     * @param  list<MenuOverride>        $overrides
     * @param  array<string, CatalogRow> $byKey
     * @return array<string, MenuOverride>
     */
    private function overridesByCanonicalKey(NavSurface $surface, array $overrides, array $byKey): array
    {
        $indexed = [];

        foreach ($overrides as $row) {
            $stored = (string) $row->key;

            if (array_key_exists($stored, $byKey)) {
                $indexed[$stored] = $row;

                continue;
            }

            $canonical = $this->canonicalKey($surface, $stored);

            if ($canonical === null) {
                // Orphaned. It has no node to decorate, so it belongs on the
                // attention panel and nowhere else — indexing it under its own
                // stale key here would silently attach it to nothing.
                continue;
            }

            $indexed[$canonical] = $row;
        }

        return $indexed;
    }

    /**
     * Which promise this stored row breaks, or null when it breaks none.
     *
     * ONE LIST, asked in two places: OverrideApplier refuses precisely these
     * rows at render (through the same Support\StoredShape coercions and the
     * same NavTree::itemKeyFitsGroup() rule), and this answers the admin's "why". If the two
     * ever disagreed, the panel would offer to repair rows the render accepts,
     * or stay silent about rows the render refuses — the second being how a
     * broken row starts looking like a normal one.
     */
    private function corruption(MenuOverride $row): ?string
    {
        // null = never renamed, which is the state of nearly every row.
        if ($row->label_override !== null) {
            $labels = StoredShape::labelMap($row->label_override);

            if ($labels === null || $labels === []) {
                return (string) trans('menu::messages.corrupt.label_map');
            }
        }

        if ($row->active_override !== null) {
            if ($row->is_group === true) {
                return (string) trans('menu::messages.corrupt.group_active');
            }

            $patterns = StoredShape::stringList($row->active_override);

            if ($patterns === null || $patterns === []) {
                return (string) trans('menu::messages.corrupt.active_patterns');
            }
        }

        // null = not moved, the state of nearly every row.
        if ($row->moved_to_group !== null && $row->moved_to_group !== '') {
            if ($row->is_group === true) {
                return (string) trans('menu::messages.corrupt.group_moved');
            }

            // Core's own prefix invariant, asked directly — NavTree::itemKeyFitsGroup()
            // is the one place the rule lives since W1.1, so the writer, the
            // applier and this panel cannot drift apart about which moves are
            // storable. The sentence is this plugin's, because it is the one the
            // admin reads.
            if (!NavTree::itemKeyFitsGroup((string) $row->key, (string) $row->moved_to_group)) {
                return InvalidEdit::coreItemCannotChangeGroup(
                    (string) $row->key,
                    (string) $row->moved_to_group,
                )->getMessage();
            }
        }

        if ($row->is_group === true && $row->icon_override !== null) {
            return (string) trans('menu::messages.corrupt.group_icon');
        }

        return null;
    }

    /**
     * @param  list<MenuOverride>        $overrides
     * @param  list<MenuCustomItem>      $customs
     * @param  array<string, CatalogRow> $byKey
     * @return list<AttentionRow>
     */
    private function attention(NavSurface $surface, array $overrides, array $customs, array $byKey): array
    {
        $customKeys = [];

        foreach ($customs as $custom) {
            $customKeys[(string) $custom->key] = true;
        }

        $rows = [];

        foreach ($overrides as $override) {
            $stored = (string) $override->key;

            // One catalog, and it holds tombstoned nodes too — so "the menu
            // declares this key" is now one lookup rather than a union of an
            // applied and a baseline read. $customKeys still matters: a DISABLED
            // custom entry is stored and contributes to no tree, and a stored
            // customisation of it is not an orphan.
            $declared = array_key_exists($stored, $byKey) || array_key_exists($stored, $customKeys);

            if ($declared) {
                // The NODE is fine. The row itself may not be — a label map
                // holding an array, an empty pattern list, a built-in item asked
                // to change section. The applier refuses exactly those on every
                // render with a durable fault whose only offered action was
                // "Mark resolved", which the next render reopened; listing them
                // here is what makes them clearable by the person reading them.
                //
                // Checked only for a DECLARED row: for an orphan the contents
                // are moot until the customisation is pointed at a live node,
                // and two rows about one id would put two different jobs in
                // front of the admin at once.
                $reason = $this->corruption($override);

                if ($reason !== null) {
                    $rows[] = new AttentionRow(
                        kind: AttentionKind::CorruptOverride,
                        key: $stored,
                        // The node is live, so the panel can offer Edit as well
                        // as Delete. Not an alias resolution: this IS the key.
                        currentKey: $stored,
                        anchorKey: null,
                        isGroup: $override->is_group === true,
                        since: $override->missing_since,
                        overrideId: (int) $override->id,
                        customItemId: null,
                        reason: $reason,
                    );
                }

                continue;
            }

            $canonical = $this->canonicalKey($surface, $stored);

            $rows[] = new AttentionRow(
                // The key still works through an alias — nothing is broken
                // today, and saying "broken" about it would send the admin
                // hunting for a fault that is not there.
                kind: $canonical === null ? AttentionKind::OrphanOverride : AttentionKind::DeprecatedKey,
                key: $stored,
                currentKey: $canonical,
                anchorKey: null,
                isGroup: $override->is_group === true,
                // null when no customer page has rendered since the upgrade that
                // broke this. The Manager detects the breakage from the catalog
                // without waiting for a render; it does not invent a date for it.
                since: $override->missing_since,
                overrideId: (int) $override->id,
                customItemId: null,
            );
        }

        foreach ($customs as $custom) {
            $anchor = (string) $custom->anchor_key;

            // '' = "at the end of the surface", which anchors to nothing and can
            // therefore never dangle.
            if ($anchor === '') {
                continue;
            }

            // A TOMBSTONED anchor still counts as living, and that is right:
            // insertAfter() finds it, the item lands next to it, and both are
            // simply not rendered. Treating a hidden anchor as dangling would put
            // "the menu no longer declares this" on the panel about a node the
            // page is drawing three rows above.
            $anchorLives = array_key_exists($anchor, $byKey) || array_key_exists($anchor, $customKeys);
            $itemLanded  = array_key_exists((string) $custom->key, $byKey);

            if ($custom->anchor_missing_since === null && ($anchorLives || $itemLanded)) {
                continue;
            }

            $rows[] = new AttentionRow(
                kind: AttentionKind::OrphanAnchor,
                key: (string) $custom->key,
                currentKey: null,
                anchorKey: $anchor,
                isGroup: $custom->is_group === true,
                since: $custom->anchor_missing_since,
                overrideId: null,
                customItemId: (int) $custom->id,
            );
        }

        return $rows;
    }
}
