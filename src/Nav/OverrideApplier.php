<?php

declare(strict_types=1);

namespace Acelle\Menu\Nav;

use Acelle\Menu\Exceptions\InvalidEdit;
use Acelle\Menu\Models\MenuCustomItem;
use Acelle\Menu\Models\MenuOverride;
use Acelle\Menu\Support\PluginState;
use Acelle\Menu\Support\StoredShape;
use App\Services\Nav\Exceptions\MalformedNavNode;
use App\Services\Nav\Exceptions\UnknownNavIcon;
use App\Services\Nav\Exceptions\UnknownNavKey;
use App\Services\Nav\Exceptions\UnsafeNavUrl;
use App\Services\Nav\NavContext;
use App\Services\Nav\NavFaultKind;
use App\Services\Nav\NavFaults;
use App\Services\Nav\NavGate;
use App\Services\Nav\NavIcons;
use App\Services\Nav\NavSurface;
use App\Services\Nav\NavTree;
use App\Services\Nav\NavUrl;
use Illuminate\Support\Facades\Log;

/**
 * The single `Hook::modify` callback this plugin registers, at
 * NavPriority::ADMIN_OVERRIDE — after every structural plugin contribution, so
 * the administrator is the tiebreaker of record.
 *
 * IT RUNS ON EVERY CUSTOMER PAGE RENDER. Four properties follow from that and
 * none of them is negotiable:
 *
 *   1. TWO QUERIES, NOT ONE PER NODE. Both tables are read whole, once per
 *      surface, memoised on the instance, and no phase reads the database again.
 *
 *      The exact steady-state cost, measured with a query log rather than
 *      claimed: a HEALTHY install is 2 SELECTs and 0 writes, and a second build
 *      in the same request is 0 queries because of the memo. An install with
 *      open faults costs the same 2 SELECTs plus at most ONE `nav_faults`
 *      UPDATE per open identity per THROTTLE WINDOW — every record() below
 *      passes NavFaults::RENDER_THROTTLE_SECONDS, so a persistent fault no
 *      longer costs one write per identity on every page view for ever. The
 *      window lives in the cache and does NOT weaken reporting:
 *      NavFaults::seenThisRequest() registers the identity before the throttle
 *      branch can return, so `nav:verify --close-resolved` still sees a
 *      throttled fault as "still happening" and cannot close it. `hits` becomes
 *      a count of windows rather than of sightings, which is the one thing the
 *      throttle costs.
 *
 *   2. ONE BAD STORED ROW MUST NOT 500 THE SIDEBAR, AND MUST NOT BE SILENT
 *      EITHER. Every operation driven by stored data is wrapped, and the two
 *      failure modes are told apart:
 *
 *        - the target key is GONE (UnknownNavKey) — the admin's data is stale,
 *          which is a normal consequence of upgrading. The row is marked
 *          durably, a core NavFault is recorded against 'acelle/menu', a
 *          warning is logged, and the remaining phases carry on.
 *        - the stored row is CORRUPT (a placement string outside the enum, a
 *          label map holding an array, `active` on a core node) — this can only
 *          come from a hand-edited database or a downgrade, because the writers
 *          refuse all of it. The single row is REFUSED, a MALFORMED_NODE fault
 *          is recorded and Log::error fires. It is not rewritten to something
 *          plausible, and it does not take the other overrides down with it.
 *
 *      Everything else — DuplicateNavKey above all — propagates untouched, so
 *      NavBuilder attributes it to 'acelle/menu', rolls this contribution back
 *      and keeps the rest of the menu. Catching it here would disguise OUR bug
 *      as the admin's stale data.
 *
 *   3. NO NavCatalog CALL, EVER. NavCatalog::has() and forManager() call
 *      NavBuilder::build(), which runs the hook chain, which runs this class
 *      again. Core now REFUSES that with a LogicException instead of recursing
 *      until the stack ends, but a refusal on the render path is still a 500;
 *      the rule here is unchanged and is the reason it never fires. Inside this
 *      class the tree in hand is the only oracle, and it is the chain-free API
 *      core documents for contributors: NavTree::canonicalKey(),
 *      NavTree::flatten(), NavTree::has().
 *
 *   4. NOTHING THIS CLASS DOES REMOVES A NODE FROM THE TREE. NavTree::hide()
 *      TOMBSTONES — the node keeps its key, its aliases and its position and
 *      carries `hidden_by`, and NavRenderer is the one place that drops it. So
 *      every phase below can name every node the plan resolved, in any order,
 *      and a hidden node still gets its stored rename, icon and position — which
 *      is what it comes back to when the hide is lifted.
 *
 * MUST BE A CONTAINER SINGLETON. `ServiceProvider::boot()` binds it with
 * `$this->app->singleton(OverrideApplier::class)`; the hook closure resolves it
 * with `app()`. Without the binding the memo is rebuilt on every build, and an
 * admin page performs several builds.
 *
 * @phpstan-import-type NavGroup from \App\Services\Nav\NavShapes
 * @phpstan-import-type NavItem from \App\Services\Nav\NavShapes
 */
final class OverrideApplier
{
    /** This plugin's slug, its nav key namespace, and the source every fault it files is attributed to. */
    public const SLUG = 'acelle/menu';

    /**
     * The label a custom node falls back to in a language it carries no wording
     * for at all.
     *
     * `label_key` is a REQUIRED field of the shape, so every custom node must
     * name one; this is what it names, and a node with no wording in some
     * language says so rather than printing its key.
     *
     * UNREACHABLE FOR A WELL-FORMED ROW since the shared label arrived. A custom
     * node must carry Support\LabelMap::EVERY_LANGUAGE ('*') — the form requires
     * the box and CustomItemWriter refuses a draft without it — and that entry
     * answers in every language a per-language entry does not. It is kept, and
     * kept honest, because a row written before that requirement, or one
     * hand-edited since, still resolves through here and must say what it is
     * rather than render an internal key at a customer.
     */
    public const FALLBACK_LABEL_KEY = 'menu::messages.custom_item_fallback';

    /**
     * @var array<string, array{overrides: list<MenuOverride>, customs: list<MenuCustomItem>}>
     *      surface value => the two tables, read once per request
     */
    private array $memo = [];

    /**
     * @param  list<NavGroup> $groups
     * @return list<NavGroup>
     */
    public function apply(array $groups, NavSurface $surface): array
    {
        // Asked of the plugin master file, not of the `plugins` table, and
        // memoised for the request — see Support\PluginState for the full
        // argument. The short version: this method runs on every menu build, and
        // an inactive plugin that still costs one SELECT per build is not
        // invisible. Not installed and installed-but-off are both "contributes
        // nothing", which §9 calls the designed way to opt out, so neither is a
        // fault.
        if (!PluginState::isActive()) {
            return $groups;
        }

        $rows = $this->rowsFor($surface);

        // ── PHASE 1 ── custom GROUPS, so an item anchored to one finds it.
        $groups = $this->insertCustomGroups($groups, $surface, $rows['customs']);

        // ── PHASE 2 ── custom ITEMS, so every phase below may name a custom key.
        $groups = $this->insertCustomItems($groups, $surface, $rows['customs']);

        // Resolve each stored key ONCE, against the tree as it now stands, and
        // decide there whether the row is an orphan. Doing it per operation
        // instead would re-file the same orphan under four different operation
        // names, and would report a rename (an alias that resolves) as four
        // DEPRECATED_ANCHOR sightings rather than one.
        $plan = $this->resolve($groups, $surface, $rows['overrides']);

        // ── PHASE 3 ── move() BEFORE hide(): moving an item into a group the
        // admin also hid must take the item with it, which is what they asked
        // for. Before reorder() too, because order is per group and a moved item
        // belongs to a different group's list.
        $groups = $this->applyMoves($groups, $surface, $plan);

        // ── PHASE 4 ── hide()/unhide(). A tombstone changes no membership, so
        // this no longer has to precede the reorders for correctness; it stays
        // here so the phase order still reads as the sequence a person would
        // perform, structure first and presentation after.
        $groups = $this->applyHides($groups, $surface, $plan);

        // ── PHASE 5 ── relabel: order-independent. The stored map is written
        // into the node verbatim, '*' entry and all — NavTree::relabelLiteral()
        // takes any non-empty string key and the RESOLUTION order lives in
        // NavRenderer::label(), which is the one place that decides what a
        // locale sees. Nothing here expands '*' into per-locale entries: doing
        // so would freeze the answer for the languages enabled today.
        //
        // A hidden node IS relabelled, deliberately — the rename is part of what
        // it comes back to when the hide is lifted, and the Manager reads it off
        // the same tree.
        $groups = $this->applyRelabels($groups, $surface, $plan);

        // ── PHASE 6 ── icon / active: order-independent.
        $groups = $this->applyFieldSets($groups, $surface, $plan);

        // ── PHASE 7 ── per-group item order, after every insert, move and hide.
        $groups = $this->applyItemOrders($groups, $surface, $plan);

        // ── PHASE 8 ── group order last: it consumes the final group list, which
        // phases 1 and 4 changed.
        return $this->applyGroupOrder($groups, $surface, $plan);
    }

    /** Drop the per-request row memo. For tests, which write rows and re-apply in one process. */
    public function flush(): void
    {
        $this->memo = [];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Rows
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @return array{overrides: list<MenuOverride>, customs: list<MenuCustomItem>}
     */
    private function rowsFor(NavSurface $surface): array
    {
        if (!array_key_exists($surface->value, $this->memo)) {
            /** @var list<MenuOverride> $overrides */
            $overrides = MenuOverride::where('surface', $surface->value)
                ->orderBy('id')
                ->get()
                ->all();

            /** @var list<MenuCustomItem> $customs */
            $customs = MenuCustomItem::where('surface', $surface->value)
                ->where('enabled', true)
                // Groups first so a group and an item anchored to it can be
                // created in either order by the admin and still resolve.
                ->orderBy('is_group', 'desc')
                ->orderBy('id')
                ->get()
                ->all();

            $this->memo[$surface->value] = ['overrides' => $overrides, 'customs' => $customs];
        }

        return $this->memo[$surface->value];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Phase 1–2 — custom nodes
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<NavGroup>       $groups
     * @param  list<MenuCustomItem> $rows
     * @return list<NavGroup>
     */
    private function insertCustomGroups(array $groups, NavSurface $surface, array $rows): array
    {
        foreach ($rows as $row) {
            if (!$row->is_group) {
                continue;
            }

            $placement = $this->placementOf($row, $surface);

            if ($placement === null) {
                continue;   // refused and reported by placementOf()
            }

            $literal = $this->groupLiteral($row, $surface);

            if ($literal === null) {
                continue;   // refused and reported by groupLiteral()
            }

            $anchor = (string) $row->anchor_key;

            try {
                $groups = match ($placement) {
                    Placement::After   => NavTree::insertGroupAfter($groups, $anchor, $literal),
                    Placement::Before  => NavTree::insertGroupBefore($groups, $anchor, $literal),
                    Placement::Append  => NavTree::appendGroup($groups, $literal),
                    Placement::Prepend => NavTree::prependGroup($groups, $literal),
                };
            } catch (UnknownNavKey $e) {
                // ONLY UnknownNavKey. A DuplicateNavKey here is OUR bug — two
                // custom rows claiming one key, or a key core has since taken —
                // and must reach NavBuilder so it is filed against this plugin
                // and this contribution is rolled back whole.
                $this->markAnchorMissing($row, $surface, $e);
                continue;
            }

            $this->clearAnchorMissing($row);
        }

        return $groups;
    }

    /**
     * @param  list<NavGroup>       $groups
     * @param  list<MenuCustomItem> $rows
     * @return list<NavGroup>
     */
    private function insertCustomItems(array $groups, NavSurface $surface, array $rows): array
    {
        foreach ($rows as $row) {
            if ($row->is_group) {
                continue;
            }

            $placement = $this->placementOf($row, $surface);

            if ($placement === null) {
                continue;
            }

            $literal = $this->itemLiteral($row, $surface);

            if ($literal === null) {
                continue;
            }

            $anchor = (string) $row->anchor_key;

            try {
                $groups = match ($placement) {
                    Placement::After   => NavTree::insertAfter($groups, $anchor, $literal),
                    Placement::Before  => NavTree::insertBefore($groups, $anchor, $literal),
                    Placement::Append  => NavTree::appendToGroup($groups, $anchor, $literal),
                    Placement::Prepend => NavTree::prependToGroup($groups, $anchor, $literal),
                };
            } catch (UnknownNavKey $e) {
                $this->markAnchorMissing($row, $surface, $e);
                continue;
            }

            $this->clearAnchorMissing($row);
        }

        return $groups;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Resolution
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Pair every stored override with the key it names in the tree in hand.
     *
     * Three outcomes, all explicit:
     *   - the key resolves exactly            → planned, and any stale orphan
     *                                           mark is cleared;
     *   - the key resolves through an alias   → planned under the CURRENT key
     *                                           (NavTree::canonicalKey has
     *                                           already filed the
     *                                           DEPRECATED_ANCHOR fault that
     *                                           tells the admin to rewrite it);
     *   - nothing answers to it               → the row is an orphan: marked
     *                                           durably, faulted, logged, and
     *                                           dropped from every phase.
     *
     * @param  list<NavGroup>    $groups
     * @param  list<MenuOverride> $rows
     * @return list<array{row: MenuOverride, key: string}>
     */
    private function resolve(array $groups, NavSurface $surface, array $rows): array
    {
        $plan = [];

        /** @var array<string, MenuOverride> $claimed canonical key => the row that got there first */
        $claimed = [];

        foreach ($rows as $row) {
            $stored = (string) $row->key;

            if ($stored === '') {
                $this->refuse($surface, '(empty)', sprintf(
                    'Menu override row #%d stores an empty nav key and was REFUSED. A row without a '
                    . 'key names no node and cannot be applied; delete it.',
                    (int) $row->id,
                ));
                continue;
            }

            $canonical = NavTree::canonicalKey($groups, $stored);

            if ($canonical === null) {
                $this->markOverrideMissing($row, $surface, $stored, 'resolve');
                continue;
            }

            if (array_key_exists($canonical, $claimed)) {
                // Two stored rows now name ONE node — normally because one of
                // them holds a former key of the other. Applying both would let
                // the later row's rename or hide overwrite the earlier one with
                // no trace, and would make reorder() throw DuplicateNavKey and
                // roll back every other edit. Keep the first, refuse the second,
                // and say so durably: the admin has to decide which one they meant.
                $this->refuse($surface, $canonical, sprintf(
                    "Menu override rows #%d ('%s') and #%d ('%s') both resolve to the nav node '%s'. "
                    . 'Row #%d was REFUSED; nothing was merged. Delete whichever customisation is stale.',
                    (int) $claimed[$canonical]->id,
                    (string) $claimed[$canonical]->key,
                    (int) $row->id,
                    $stored,
                    $canonical,
                    (int) $row->id,
                ), NavFaultKind::DUPLICATE_KEY);
                continue;
            }

            $claimed[$canonical] = $row;
            $this->clearOverrideMissing($row);

            $plan[] = ['row' => $row, 'key' => $canonical];
        }

        return $plan;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Phase 3–8 — the stored edits
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<NavGroup>                            $groups
     * @param  list<array{row: MenuOverride, key: string}> $plan
     * @return list<NavGroup>
     */
    private function applyMoves(array $groups, NavSurface $surface, array $plan): array
    {
        foreach ($plan as $entry) {
            $row    = $entry['row'];
            $target = $row->moved_to_group;

            // null = not moved, which is the state of nearly every row.
            if ($target === null || $target === '') {
                continue;
            }

            if ($row->is_group) {
                $this->refuse($surface, $entry['key'], sprintf(
                    "Menu override row #%d moves the GROUP '%s' into '%s' and was REFUSED: a group "
                    . 'has no parent. The writer refuses this, so the row was hand-written.',
                    (int) $row->id,
                    $entry['key'],
                    $target,
                ));
                continue;
            }

            // Core's OWN prefix invariant, asked ahead of the write — one rule,
            // one place. NavTree::move() refuses this combination too, but it
            // refuses by throwing MalformedNavNode, and asking first turns a
            // stored row written by an older release into ONE refused row with a
            // sentence the admin can act on rather than a generic core message.
            if (!NavTree::itemKeyFitsGroup($entry['key'], $target)) {
                $this->refuse($surface, $entry['key'], sprintf(
                    'Menu override row #%d was REFUSED: %s The writer refuses this, so the row was '
                    . 'hand-written or written by an older release.',
                    (int) $row->id,
                    InvalidEdit::coreItemCannotChangeGroup($entry['key'], $target)->getMessage(),
                ));
                continue;
            }

            try {
                $groups = NavTree::move($groups, $entry['key'], $target);
            } catch (UnknownNavKey $e) {
                // $e->anchor names WHICH key was missing. The row's own key
                // resolved a moment ago, so this is the destination group —
                // a different defect from an orphaned row, and marking the row
                // missing would put "you customised a node that no longer
                // exists" on screen about a node that plainly does exist.
                $this->reportMissingCounterpart($surface, $e, sprintf(
                    "Menu override row #%d moves '%s' into the group '%s', which the menu no longer "
                    . 'declares. The item was left where it is.',
                    (int) $row->id,
                    $entry['key'],
                    $target,
                ));
            }
        }

        return $groups;
    }

    /**
     * @param  list<NavGroup>                            $groups
     * @param  list<array{row: MenuOverride, key: string}> $plan
     * @return list<NavGroup>
     */
    private function applyHides(array $groups, NavSurface $surface, array $plan): array
    {
        foreach ($plan as $entry) {
            // TRI-STATE. null = the admin stated no opinion about this node's
            // visibility, which is the state of nearly every row and is NOT the
            // same as false: whoever declared the node decides.
            $wanted = $entry['row']->is_hidden;

            if ($wanted === null) {
                continue;
            }

            try {
                // true  — the admin hides it: NavTree::hide() appends this
                //         plugin's slug to `hidden_by` and the node stays in the
                //         tree, listed and attributed, for the Manager to show.
                // false — the admin OVERRULES every contributor that hid it.
                //         This plugin runs at NavPriority::ADMIN_OVERRIDE, last,
                //         which is the whole mechanism behind design §8.4 point
                //         6 — NavTree is never told who the admin is.
                $groups = $wanted
                    ? NavTree::hide($groups, $entry['key'])
                    : NavTree::unhide($groups, $entry['key']);
            } catch (UnknownNavKey $e) {
                $this->markOverrideMissing($entry['row'], $surface, $entry['key'], $wanted ? 'hide' : 'unhide');
            }
        }

        return $groups;
    }

    /**
     * @param  list<NavGroup>                            $groups
     * @param  list<array{row: MenuOverride, key: string}> $plan
     * @return list<NavGroup>
     */
    private function applyRelabels(array $groups, NavSurface $surface, array $plan): array
    {
        foreach ($plan as $entry) {
            $row = $entry['row'];

            // null = never renamed. The normal state of nearly every row.
            if ($row->label_override === null) {
                continue;
            }

            $labels = $this->labelMap($row->label_override);

            if ($labels === null || $labels === []) {
                $this->refuse($surface, $entry['key'], sprintf(
                    "Menu override row #%d stores a label override for '%s' that is empty, is not a "
                    . "map of text, or keys an entry by something that is neither '*' nor a locale "
                    . 'code, and it was REFUSED. The writer refuses all three, so the row was '
                    . 'hand-written or written by an older release.',
                    (int) $row->id,
                    $entry['key'],
                ));
                continue;
            }

            try {
                $groups = NavTree::relabelLiteral($groups, $entry['key'], $labels);
            } catch (MalformedNavNode $e) {
                // Reachable only from stored data core refuses to write into a
                // node — nothing else in this phase can raise it. Refuse the one
                // row loudly rather than let it roll back every other edit.
                $this->refuse($surface, $entry['key'], sprintf(
                    'Menu override row #%d was REFUSED by core: %s',
                    (int) $row->id,
                    $e->getMessage(),
                ));
            }
        }

        return $groups;
    }

    /**
     * @param  list<NavGroup>                            $groups
     * @param  list<array{row: MenuOverride, key: string}> $plan
     * @return list<NavGroup>
     */
    private function applyFieldSets(array $groups, NavSurface $surface, array $plan): array
    {
        foreach ($plan as $entry) {
            $row = $entry['row'];

            // null = not overridden, for both fields below.
            if ($row->icon_override !== null) {
                $groups = $this->setField($groups, $surface, $entry, 'icon', $row->icon_override);
            }

            if ($row->active_override !== null) {
                $patterns = $this->stringList($row->active_override);

                if ($patterns === null || $patterns === []) {
                    // An item with an empty `active` AND no `active_routes` can
                    // never highlight, and NavTree::assertWellFormed refuses it
                    // on the next build — which would roll back this whole
                    // contribution. Refuse the row here, where the cause is known.
                    $this->refuse($surface, $entry['key'], sprintf(
                        "Menu override row #%d stores highlight patterns for '%s' that are empty or "
                        . 'are not a list of strings, and it was REFUSED. An item with no pattern at '
                        . 'all could never highlight.',
                        (int) $row->id,
                        $entry['key'],
                    ));
                    continue;
                }

                $groups = $this->setField($groups, $surface, $entry, 'active', $patterns);
            }
        }

        return $groups;
    }

    /**
     * @param  list<NavGroup>                        $groups
     * @param  array{row: MenuOverride, key: string} $entry
     * @param  'icon'|'active'                       $field
     * @param  string|list<string>                   $value
     * @return list<NavGroup>
     */
    private function setField(array $groups, NavSurface $surface, array $entry, string $field, string|array $value): array
    {
        if ($entry['row']->is_group) {
            // NavShapes gives a group neither field; NavTree::set() throws.
            $this->refuse($surface, $entry['key'], sprintf(
                "Menu override row #%d sets '%s' on the GROUP '%s' and was REFUSED: a group declares "
                . 'no icon and no highlight patterns.',
                (int) $entry['row']->id,
                $field,
                $entry['key'],
            ));

            return $groups;
        }

        try {
            return NavTree::set($groups, $entry['key'], $field, $value);
        } catch (MalformedNavNode $e) {
            // Two stored-data causes, both refused by the writer and therefore
            // both meaning the row predates it or was hand-written: `active` on
            // a core-sourced node (ruling D5), and an icon name that renders as
            // neither a bespoke SVG nor a Material ligature.
            $this->refuse($surface, $entry['key'], sprintf(
                'Menu override row #%d was REFUSED by core: %s',
                (int) $entry['row']->id,
                $e->getMessage(),
            ));

            return $groups;
        } catch (UnknownNavIcon $e) {
            $this->refuse($surface, $entry['key'], sprintf(
                'Menu override row #%d was REFUSED by core: %s',
                (int) $entry['row']->id,
                $e->getMessage(),
            ));

            return $groups;
        }
    }

    /**
     * @param  list<NavGroup>                            $groups
     * @param  list<array{row: MenuOverride, key: string}> $plan
     * @return list<NavGroup>
     */
    private function applyItemOrders(array $groups, NavSurface $surface, array $plan): array
    {
        $membership = $this->membership($groups);

        /** @var array<string, list<array{key: string, position: int, id: int}>> $byGroup */
        $byGroup = [];

        foreach ($plan as $entry) {
            $row = $entry['row'];

            // null = the admin never stated an opinion about this node's
            // position, which is a different thing from position 0.
            if ($row->position === null || $row->is_group) {
                continue;
            }

            $key = $entry['key'];

            if (!array_key_exists($key, $membership)) {
                // NOT a hidden node: a hide is a tombstone and leaves the node
                // in the tree with its membership intact, so this is reachable
                // only if the key resolved at the start of the build and
                // something in phases 1–6 then took it out — which nothing
                // does. A contradiction, not stale data. Say so.
                $this->refuse($surface, $key, sprintf(
                    "Menu override row #%d stores a position for '%s', which resolved at the start of "
                    . 'this build and is no longer in the tree. Nothing the Menu Manager does removes '
                    . 'a node, so this is a defect in the Menu Manager rather than stale data.',
                    (int) $row->id,
                    $key,
                ));
                continue;
            }

            $byGroup[$membership[$key]][] = [
                'key'      => $key,
                'position' => (int) $row->position,
                'id'       => (int) $row->id,
            ];
        }

        foreach ($byGroup as $groupKey => $entries) {
            $groups = $this->reorderOneGroup($groups, $surface, $groupKey, $entries);
        }

        return $groups;
    }

    /**
     * @param  list<NavGroup>                                       $groups
     * @param  list<array{key: string, position: int, id: int}>      $entries
     * @return list<NavGroup>
     */
    private function reorderOneGroup(array $groups, NavSurface $surface, string $groupKey, array $entries): array
    {
        usort($entries, static fn (array $a, array $b): int => [$a['position'], $a['id']] <=> [$b['position'], $b['id']]);

        $orderedKeys = array_map(static fn (array $e): string => $e['key'], $entries);

        try {
            // PARTIAL, not reorder(): reorder() throws on the first listed key
            // the group does not hold, and a throw here would reach NavBuilder
            // and roll back EVERY Menu Manager edit — every rename, every hide,
            // every custom entry — over one stale stored row. The partial
            // variant applies the rest and HANDS BACK what it could not place,
            // which is reported below rather than swallowed.
            $result = NavTree::reorderPartial($groups, $groupKey, $orderedKeys);
        } catch (UnknownNavKey $e) {
            // $groupKey itself names no group. Not droppable by design — the
            // container vanishing is not the same failure as a member vanishing.
            $this->refuse($surface, $groupKey, sprintf(
                "Menu Manager could not order the items of '%s' and left them in their declared "
                . 'order: %s',
                $groupKey,
                $e->getMessage(),
            ));

            return $groups;
        }

        if ($result['dropped'] !== []) {
            // Every key here was checked against the membership map built from
            // this exact tree a moment ago, so a drop is a defect in this class
            // rather than stale data — and it is named, not counted.
            $this->refuse($surface, $groupKey, sprintf(
                "Menu Manager ordered the items of '%s' without %s, which the group does not hold. "
                . 'Every one of them was in this tree when the order was planned, so this is a defect '
                . 'in the Menu Manager.',
                $groupKey,
                "'" . implode("', '", $result['dropped']) . "'",
            ));
        }

        return $result['groups'];
    }

    /**
     * @param  list<NavGroup>                            $groups
     * @param  list<array{row: MenuOverride, key: string}> $plan
     * @return list<NavGroup>
     */
    private function applyGroupOrder(array $groups, NavSurface $surface, array $plan): array
    {
        $membership = $this->membership($groups);

        /** @var list<array{key: string, position: int, id: int}> $entries */
        $entries = [];

        foreach ($plan as $entry) {
            $row = $entry['row'];

            if ($row->position === null || !$row->is_group) {
                continue;
            }

            $key = $entry['key'];

            // A group is its own container in the membership map, so a group in
            // the tree maps to itself — a hidden one included, since a tombstone
            // does not change membership.
            if (($membership[$key] ?? null) !== $key) {
                $this->refuse($surface, $key, sprintf(
                    "Menu override row #%d stores a position for the group '%s', which is no longer a "
                    . 'group in this tree. Nothing the Menu Manager does removes a node, so this is a '
                    . 'defect in the Menu Manager rather than stale data.',
                    (int) $row->id,
                    $key,
                ));
                continue;
            }

            $entries[] = ['key' => $key, 'position' => (int) $row->position, 'id' => (int) $row->id];
        }

        if ($entries === []) {
            return $groups;
        }

        usort($entries, static fn (array $a, array $b): int => [$a['position'], $a['id']] <=> [$b['position'], $b['id']]);

        // PARTIAL for the same reason as the item order above: one stale stored
        // key must cost that key's position, not the entire contribution.
        $result = NavTree::reorderGroupsPartial(
            $groups,
            array_map(static fn (array $e): string => $e['key'], $entries),
        );

        if ($result['dropped'] !== []) {
            $this->refuse($surface, '', sprintf(
                'Menu Manager ordered the menu sections without %s, which are not sections of this '
                . 'menu. Every one of them was in this tree when the order was planned, so this is a '
                . 'defect in the Menu Manager.',
                "'" . implode("', '", $result['dropped']) . "'",
            ));
        }

        return $result['groups'];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Literals
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * A stored custom item, as a NavItem literal — or null when the row is
     * corrupt, in which case it has already been refused and reported.
     *
     * Every field is validated HERE rather than left to
     * NavTree::assertWellFormed, because that check runs in NavBuilder AFTER
     * this callback returns: a bad icon or an empty pattern list discovered
     * there rolls back the entire Menu Manager contribution — every rename,
     * every hide, every other custom item — over one row.
     *
     * @return NavItem|null
     */
    private function itemLiteral(MenuCustomItem $row, NavSurface $surface): ?array
    {
        $key = (string) $row->key;

        $icon = $row->icon;

        if (!is_string($icon) || $icon === '') {
            $this->refuseCustom($row, $surface, 'declares no icon, which an item requires');

            return null;
        }

        try {
            NavIcons::assertRenderable($icon, $key);
        } catch (UnknownNavIcon $e) {
            $this->refuseCustom($row, $surface, 'declares an icon core cannot render: ' . $e->getMessage());

            return null;
        }

        $url = $row->url_value;

        if (!is_string($url) || $url === '') {
            $this->refuseCustom($row, $surface, 'declares no address to link to');

            return null;
        }

        try {
            // Core validates the PRODUCED string at render (NavUrl is render-time
            // policy). Ours is a stored literal, so it can be validated once here
            // as well — which turns "one item silently drops on every page view"
            // into one refusal with a reason attached.
            NavUrl::assertSafe($url, $key);
        } catch (UnsafeNavUrl $e) {
            $this->refuseCustom($row, $surface, 'declares an unsafe address: ' . $e->getMessage());

            return null;
        }

        $active = $this->stringList($row->active_patterns);

        if ($active === null || $active === []) {
            $this->refuseCustom(
                $row,
                $surface,
                'declares no highlight pattern, so it could never highlight (core refuses such an item)',
            );

            return null;
        }

        $labels = $this->labelMap($row->label);

        if ($labels === null || $labels === []) {
            $this->refuseCustom($row, $surface, 'carries no label in any language');

            return null;
        }

        /** @var NavItem $item */
        $item = [
            'key'            => $key,
            'label_key'      => self::FALLBACK_LABEL_KEY,
            'label_override' => $labels,
            'icon'           => $icon,
            // Closes over the STRING, never over the model: a NavItem may be
            // held across a build and a live Eloquent row in a closure on the
            // render path is a lazy query waiting to happen.
            'url'    => static fn (NavContext $context): string => $url,
            'active' => $active,
            ...NavGate::always(),
        ];

        if ($row->target === 'blank') {
            $item['attrs'] = ['target' => '_blank', 'rel' => 'noopener'];
        }

        return $item;
    }

    /**
     * @return NavGroup|null
     */
    private function groupLiteral(MenuCustomItem $row, NavSurface $surface): ?array
    {
        $labels = $this->labelMap($row->label);

        if ($labels === null || $labels === []) {
            $this->refuseCustom($row, $surface, 'carries no label in any language');

            return null;
        }

        return [
            'key'            => (string) $row->key,
            'label_key'      => self::FALLBACK_LABEL_KEY,
            'label_override' => $labels,
            // A new section starts empty and renders nothing until the admin
            // moves an item into it — a group renders iff one of its items
            // resolved visible (invariant I1).
            'items' => [],
        ];
    }

    private function placementOf(MenuCustomItem $row, NavSurface $surface): ?Placement
    {
        $placement = Placement::tryFrom((string) $row->placement);

        if ($placement === null) {
            $this->refuseCustom($row, $surface, sprintf(
                "stores the placement '%s', which is not one of after / before / append / prepend",
                (string) $row->placement,
            ));

            return null;
        }

        return $placement;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Tree helpers — the tree in hand is the only oracle (see the class note)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * key => the group key it lives in. A GROUP maps to itself.
     *
     * @param  list<NavGroup> $groups
     * @return array<string, string>
     */
    private function membership(array $groups): array
    {
        $map = [];

        foreach (NavTree::flatten($groups) as $row) {
            $map[(string) $row['key']] = (string) $row['group_key'];
        }

        return $map;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Stored-value coercion lives in Support\StoredShape, which the Manager's
    // reader asks too: both have to agree about which rows are storable, or the
    // page that repairs a refused row would disagree with the render that
    // refused it. Every one of those methods answers null for "the stored JSON
    // is not the shape this column promises", and every caller here refuses the
    // row on null rather than substituting a plausible value.
    // ─────────────────────────────────────────────────────────────────────────

    /** @return array<string, string>|null */
    private function labelMap(mixed $raw): ?array
    {
        return StoredShape::labelMap($raw);
    }

    /** @return list<string>|null */
    private function stringList(mixed $raw): ?array
    {
        return StoredShape::stringList($raw);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Reporting. Four things happen, and skipping any one of them is a defect:
    // a log line to grep, a durable core fault the admin's panel reads, a
    // durable per-row mark that answers "since when", and the remaining phases
    // carrying on.
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * The override row names a node nothing in the tree answers to.
     */
    private function markOverrideMissing(MenuOverride $row, NavSurface $surface, string $key, string $operation): void
    {
        $message = sprintf(
            "The menu no longer declares '%s', which a stored customisation (row #%d, operation "
            . "'%s') targets. The customisation was NOT applied. Migrate it to the node that "
            . 'replaced it, or delete it, from the Menu Manager.',
            $key,
            (int) $row->id,
            $operation,
        );

        Log::warning('[menu] stored override targets a key the menu no longer declares', [
            'surface'   => $surface->value,
            'key'       => $key,
            'operation' => $operation,
            'row_id'    => (int) $row->id,
        ]);

        NavFaults::record($surface, NavFaultKind::MISSING_TARGET, $key, self::SLUG, $message, NavFaults::RENDER_THROTTLE_SECONDS);

        // Written ONCE, so the render path performs at most one UPDATE per row
        // ever and the timestamp answers "since when" rather than "as of the
        // last page view".
        if ($row->missing_since === null) {
            $row->missing_since  = now();
            $row->missing_reason = MenuOverride::MISSING_REASON_UNKNOWN_KEY;
            $row->save();
        }
    }

    /**
     * The key came back — the plugin that declared it was re-activated, the
     * upgrade that dropped it was rolled back, the admin migrated the row.
     *
     * The mark is cleared, and it is cleared HERE rather than by an admin
     * action, because leaving it would keep "the menu no longer declares this"
     * on the Needs-attention panel about a node that is plainly on the menu —
     * a panel that lies is worse than no panel. This is not auto-healing: the
     * stored edit is never rewritten, only the observation about it, and only
     * when the observation has stopped being true.
     */
    private function clearOverrideMissing(MenuOverride $row): void
    {
        if ($row->missing_since === null) {
            return;
        }

        $row->missing_since  = null;
        $row->missing_reason = null;
        $row->save();
    }

    private function markAnchorMissing(MenuCustomItem $row, NavSurface $surface, UnknownNavKey $exception): void
    {
        $message = sprintf(
            "The custom menu node '%s' is attached to '%s', which the menu no longer declares, so it "
            . 'was NOT inserted. Choose a new position for it, or delete it, from the Menu Manager.',
            (string) $row->key,
            $exception->anchor,
        );

        Log::warning('[menu] custom menu node is anchored to a key the menu no longer declares', [
            'surface' => $surface->value,
            'key'     => (string) $row->key,
            'anchor'  => $exception->anchor,
            'row_id'  => (int) $row->id,
        ]);

        // The KIND comes from core's own classification of the failure, not from
        // a guess here: UnknownNavKey::anchor() carries MISSING_ANCHOR and
        // ::target() carries MISSING_TARGET, and re-deciding it would file the
        // same defect under two taxonomies depending on who noticed it.
        NavFaults::record($surface, $exception->kind, $exception->anchor, self::SLUG, $message, NavFaults::RENDER_THROTTLE_SECONDS);

        if ($row->anchor_missing_since === null) {
            $row->anchor_missing_since = now();
            $row->save();
        }
    }

    private function clearAnchorMissing(MenuCustomItem $row): void
    {
        if ($row->anchor_missing_since === null) {
            return;
        }

        $row->anchor_missing_since = null;
        $row->save();
    }

    /**
     * A key OTHER than the row's own target is missing — today only a move's
     * destination group.
     *
     * No per-row mark: the row is not an orphan, its destination is, and
     * flagging the row would put the wrong sentence in front of the admin. The
     * durable core fault carries the missing key and names this plugin as the
     * reporter, so it still surfaces on the faults panel and in `nav:verify`.
     */
    private function reportMissingCounterpart(NavSurface $surface, UnknownNavKey $exception, string $message): void
    {
        Log::warning('[menu] a stored menu customisation names a second key the menu no longer declares', [
            'surface' => $surface->value,
            'anchor'  => $exception->anchor,
        ]);

        NavFaults::record($surface, $exception->kind, $exception->anchor, self::SLUG, $message, NavFaults::RENDER_THROTTLE_SECONDS);
    }

    /**
     * A stored row violates an invariant the writers enforce — it can only have
     * come from a hand-edited database, a downgrade, or a defect in this class.
     *
     * Refused, never rewritten to something plausible: the admin's node does not
     * appear, the fault panel says why, and the log carries the row id.
     */
    private function refuse(
        NavSurface $surface,
        string $key,
        string $message,
        NavFaultKind $kind = NavFaultKind::MALFORMED_NODE,
    ): void {
        Log::error('[menu] ' . $message, ['surface' => $surface->value, 'key' => $key]);

        NavFaults::record($surface, $kind, $key, self::SLUG, $message, NavFaults::RENDER_THROTTLE_SECONDS);
    }

    private function refuseCustom(MenuCustomItem $row, NavSurface $surface, string $why): void
    {
        $this->refuse($surface, (string) $row->key, sprintf(
            "The custom menu node '%s' (row #%d) %s, and it was REFUSED. Edit or delete it in the "
            . 'Menu Manager.',
            (string) $row->key,
            (int) $row->id,
            $why,
        ));
    }
}
