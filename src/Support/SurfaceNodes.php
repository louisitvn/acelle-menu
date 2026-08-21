<?php

declare(strict_types=1);

namespace Acelle\Menu\Support;

use App\Services\Nav\NavBuilder;
use App\Services\Nav\NavSurface;
use App\Services\Nav\NavTree;

/**
 * The existence oracle the validation rules ask — ONE tree, one answer.
 *
 * It used to hold two. `NavTree::hide()` DELETED the node, so the built tree
 * could not answer for anything any contributor had hidden, and every question
 * about a hidden node had to be asked of a SECOND build taken with this plugin's
 * applier suspended. That second tree also could not see this plugin's own
 * custom entries, so a third vocabulary — "known anywhere" — existed purely to
 * paper the two halves back together.
 *
 * W1.1 made hide() a TOMBSTONE: a hidden node stays in the tree, keeps its key
 * and its aliases, and carries `hidden_by`. `NavRenderer` is the one place that
 * drops it, and this class is not that place. So the built tree now answers
 * every question the Manager has — including "may I un-hide this?" — and the
 * baseline tree, the suspend flag, the union vocabulary and the duplicated
 * `editable_active` rule are all gone with it.
 *
 * The tree is memoised for the life of the request. Validation runs before any
 * write, so the memo can never serve a value a write in the same request has
 * invalidated; flush() exists for tests, which perform several
 * write-then-validate cycles inside one process.
 *
 * @phpstan-import-type NavGroup from \App\Services\Nav\NavShapes
 */
final class SurfaceNodes
{
    /** @var array<string, list<NavGroup>> */
    private static array $trees = [];

    /** @var array<string, array<string, array{is_group: bool, source: string, group_key: string, hidden_by: list<string>}>> */
    private static array $indexes = [];

    /**
     * Everything this surface declares: every contributor, this plugin's own
     * overrides and custom entries included, and every tombstoned node too.
     *
     * @return list<NavGroup>
     */
    public static function tree(NavSurface $surface): array
    {
        if (!array_key_exists($surface->value, self::$trees)) {
            self::$trees[$surface->value] = NavBuilder::build($surface)['groups'];
        }

        return self::$trees[$surface->value];
    }

    /**
     * Does this surface declare $key at all — group or item, hidden or not,
     * aliases included?
     *
     * The single existence question the Manager asks. Both halves of the old
     * union collapse into it: a node the admin hid is in this tree (tombstoned,
     * not deleted) and so is a custom entry this plugin inserted.
     */
    public static function known(NavSurface $surface, string $key): bool
    {
        return NavTree::has(self::tree($surface), $key);
    }

    /**
     * true = group, false = item, null = the surface does not declare $key at
     * all. Three states, and the caller must handle all three: "not there" is
     * not "not a group".
     */
    public static function isGroup(NavSurface $surface, string $key): ?bool
    {
        $row = self::lookup($surface, $key);

        return $row === null ? null : $row['is_group'];
    }

    /**
     * May the admin edit this node's `active` patterns?
     *
     * Core's own `editable_active`, read off the row rather than re-derived: the
     * rule ("a group has no patterns at all; a core-sourced item's are read-only
     * by ruling D5") lived here in a private copy while a hidden node had no
     * catalog row to read it from. It has one now.
     *
     * null = the surface does not declare $key.
     */
    public static function activeEditable(NavSurface $surface, string $key): ?bool
    {
        $row = self::lookup($surface, $key);

        if ($row === null) {
            return null;
        }

        // The same expression NavCatalog::forManager() emits as
        // `editable_active`. Kept as one line here, on one row shape, so a
        // change to the rule in core is one grep — not a rule re-derived in
        // several files that would let the writer accept an edit NavTree::set()
        // then refuses at render.
        //
        // 'core' is safe to compare as a literal ONLY because index() has already
        // refused the one value that would make this test disagree with the
        // catalog's — see the NavTree::UNSTAMPED guard there.
        return !$row['is_group'] && $row['source'] !== 'core';
    }

    /**
     * Who has this node tombstoned, in chain order. [] = nobody.
     *
     * The data behind design §8.4 point 6's amber chip, for the one caller that
     * needs it before a catalog row exists: the edit form, deciding whether
     * "always shown" is an instruction with something to overrule. null = the
     * surface does not declare $key.
     *
     * @return list<string>|null
     */
    public static function hiddenBy(NavSurface $surface, string $key): ?array
    {
        $row = self::lookup($surface, $key);

        return $row === null ? null : $row['hidden_by'];
    }

    /**
     * The key of the group a node belongs to. For a group this is its own key.
     * null = the surface does not declare $key.
     */
    public static function groupOf(NavSurface $surface, string $key): ?string
    {
        $row = self::lookup($surface, $key);

        return $row === null ? null : $row['group_key'];
    }

    /**
     * $key resolved through this surface's aliases to the key the tree actually
     * holds. null = nothing answers to it.
     */
    public static function canonical(NavSurface $surface, string $key): ?string
    {
        return NavTree::canonicalKey(self::tree($surface), $key);
    }

    /** Drop the memo. For tests that write and then re-validate in one process. */
    public static function flush(): void
    {
        self::$trees   = [];
        self::$indexes = [];
    }

    /**
     * @return array{is_group: bool, source: string, group_key: string, hidden_by: list<string>}|null
     */
    private static function lookup(NavSurface $surface, string $key): ?array
    {
        $index = self::index($surface);

        if (array_key_exists($key, $index)) {
            return $index[$key];
        }

        // Not an exact key. It may still be a FORMER key of a node the
        // application renamed — canonicalKey() resolves those, and records the
        // DEPRECATED_ANCHOR fault that says the admin is holding a stale key.
        // That is a fault worth recording even from a form submission: it is
        // exactly the signal the Manager's "rewrite to the current key" action
        // is driven by.
        $canonical = NavTree::canonicalKey(self::tree($surface), $key);

        if ($canonical === null) {
            return null;
        }

        return $index[$canonical] ?? null;
    }

    /** @return array<string, array{is_group: bool, source: string, group_key: string, hidden_by: list<string>}> */
    private static function index(NavSurface $surface): array
    {
        if (array_key_exists($surface->value, self::$indexes)) {
            return self::$indexes[$surface->value];
        }

        $index = [];

        foreach (NavTree::flatten(self::tree($surface)) as $row) {
            /** @var list<string> $hiddenBy */
            $hiddenBy = $row['hidden_by'];

            $key    = (string) $row['key'];
            $source = (string) $row['source'];

            if ($source === NavTree::UNSTAMPED) {
                // UNREACHABLE, AND REFUSED RATHER THAN NORMALISED. The two
                // projections of a node's origin do NOT agree on this one state:
                // NavTree::flatten() names it (mid-chain an unstamped node is the
                // running contributor's, not core), while NavCatalog::forManager()
                // answers 'core' because it only ever reads a built tree. This
                // class reads a built tree too — NavBuilder stamps the core
                // catalog before the chain and re-stamps after every contributor —
                // so an unstamped row here means that guarantee broke.
                //
                // Guessing would silently invert ruling D5: activeEditable()
                // tests `source !== 'core'`, so an unstamped node would be
                // reported EDITABLE by the form validator while the Manager row
                // built from the catalog reports it read-only, and the writer
                // would accept an edit NavTree::set() then refuses at render.
                // That is the drift this class's docblock claims to have deleted,
                // so it fails loudly instead.
                throw new \LogicException(
                    "Nav node '{$key}' on surface '{$surface->value}' came back from a BUILT tree with no "
                    . 'source stamp. NavBuilder guarantees every node is stamped, so this is a core '
                    . 'invariant breach, not a menu fault — the Menu Manager refuses to guess whether '
                    . 'the node is core-owned, because that answer decides whether its highlight '
                    . 'patterns are editable.'
                );
            }

            $index[$key] = [
                'is_group'  => (bool) $row['is_group'],
                'source'    => $source,
                'group_key' => (string) $row['group_key'],
                'hidden_by' => $hiddenBy,
            ];
        }

        self::$indexes[$surface->value] = $index;

        return $index;
    }
}
