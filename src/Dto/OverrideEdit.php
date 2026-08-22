<?php

declare(strict_types=1);

namespace Acelle\Menu\Dto;

use App\Services\Nav\NavSurface;

/**
 * One admin edit to a node that already exists — the validated form, in types.
 *
 * Every nullable field below means the SAME thing and only that thing: "the
 * admin expressed no opinion about this, leave the declared value alone". None
 * of them means "reset to default" and none means "empty"; those are separate
 * verbs (OverrideWriter::reset, and an explicit empty list where the field
 * allows one), because collapsing "unset" into "cleared" is how a form that
 * simply did not render a field silently wipes a stored value.
 */
final class OverrideEdit
{
    /**
     * @param bool|null $hidden TRI-STATE, and the three states are genuinely
     *        different instructions rather than a boolean plus a default:
     *        null  = the admin states no opinion; whoever declared the node
     *                decides, which is where every untouched node sits.
     *        true  = the admin hides it (NavTree::hide).
     *        false = the admin OVERRULES every contributor that hid it
     *                (NavTree::unhide). Not "the default": a plugin hides its
     *                node on every render, so "no opinion" would leave it hidden
     *                for ever. This state only became expressible in W1.1, when
     *                hide() started tombstoning instead of deleting.
     * @param array<string, string>|null $labels the literal labels, keyed by
     *        locale code EXCEPT for the one reserved key
     *        Support\LabelMap::EVERY_LANGUAGE ('*'), which means "this label, in
     *        every language". Read LabelMap for the resolution order and for why
     *        the shared entry is a key of its own rather than the default
     *        locale's entry promoted.
     *
     *        Four shapes, and they are four different instructions:
     *          null                    not renamed at all — the state of nearly
     *                                  every node;
     *          ['*' => 'x']            renamed to "x" in every language;
     *          ['de' => 'x']           renamed in German only, every other
     *                                  language keeps the built-in wording;
     *          ['*' => 'x','de' => 'y'] both, German winning for German.
     *
     *        NEVER the empty array: an override that renames nothing is
     *        indistinguishable in the UI from one that renames everything, and
     *        NavTree::relabelLiteral() refuses [] for the same reason.
     *        UpdateNodeRequest maps "every field blank" to null.
     * @param list<string>|null $active null = the declared patterns stand.
     *        Never the empty list: core refuses an item whose `active` and
     *        `active_routes` are both empty, and nothing this plugin can read
     *        reports a node's `active_routes` — see UpdateNodeRequest for the
     *        full argument and the configuration it costs.
     */
    public function __construct(
        public readonly NavSurface $surface,
        public readonly string $key,
        public readonly bool $isGroup,
        public readonly ?bool $hidden,
        public readonly ?array $labels,
        public readonly ?string $movedToGroup,
        public readonly ?string $icon,
        public readonly ?array $active,
    ) {}
}
