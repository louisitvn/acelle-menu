<?php

declare(strict_types=1);

namespace Acelle\Menu\Nav;

/**
 * Where a custom node is attached, as a TYPE rather than as the raw string in
 * `acelle_menu_custom_items.placement`.
 *
 * The column is a string because a stored row must stay readable after a
 * downgrade, but the applier never match()es a raw string: it calls tryFrom()
 * once and branches on the enum. A value outside this set is therefore a single
 * named state — "the stored row is corrupt" — handled in exactly one place
 * (OverrideApplier::placementOf), instead of an UnhandledMatchError raised from
 * whichever phase happened to touch the row first, which would 500 every
 * customer page over one bad row.
 */
enum Placement: string
{
    /** NavTree::insertAfter (item) / insertGroupAfter (group); anchor = a sibling. */
    case After = 'after';

    /** NavTree::insertBefore (item) / insertGroupBefore (group); anchor = a sibling. */
    case Before = 'before';

    /** NavTree::appendToGroup (item, anchor = a group) / appendGroup (group, anchor = ''). */
    case Append = 'append';

    /**
     * NavTree::prependToGroup (item, anchor = a group) / prependGroup (group,
     * anchor = '').
     *
     * Expressible for a GROUP since W1.1. Core used to ship insertGroupAfter,
     * insertGroupBefore and appendGroup and no prependGroup, so "a new section at
     * the very top" had no primitive behind it: the form refused the combination,
     * the writer threw and the applier refused any stored row that carried it —
     * none of which was a silent rewrite to Append, but all of which was a hole a
     * non-developer noticed at once. NavTree::prependGroup() closed it.
     */
    case Prepend = 'prepend';

    /** True when this placement names a sibling node rather than a container. */
    public function anchorsToSibling(): bool
    {
        // No default arm: a placement added later must answer this explicitly.
        return match ($this) {
            self::After, self::Before   => true,
            self::Append, self::Prepend => false,
        };
    }
}
