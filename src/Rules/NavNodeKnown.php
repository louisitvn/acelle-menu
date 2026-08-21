<?php

declare(strict_types=1);

namespace Acelle\Menu\Rules;

use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\NavSurface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The key names a node the Manager LISTS on this surface.
 *
 * ONE question of ONE tree since W1.1. It used to be the union of two, and both
 * halves were load-bearing: the suspended-applier baseline missed this plugin's
 * own custom entries, so an entry the admin created had an Edit button that
 * opened a form refusing its own key; and the built tree missed every hidden
 * node, because hide() DELETED it, so un-hiding — an edit this UI exists to make
 * — could not name its target. A tombstoned node is in the built tree, so both
 * halves are now the same lookup.
 *
 * {@see NavNodeExists} is the different question — "is it in the tree the
 * applier will insert into?" — which is what an ANCHOR must satisfy.
 *
 * Alias-aware: a key the application has since renamed still resolves, and
 * resolving it records core's DEPRECATED_ANCHOR fault, which is what drives the
 * Manager's "rewrite to the current key" action.
 */
final class NavNodeKnown implements ValidationRule
{
    public function __construct(private readonly NavSurface $surface) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail(trans('menu::messages.error.key_not_a_string'));

            return;
        }

        if (!SurfaceNodes::known($this->surface, $value)) {
            $fail(trans('menu::messages.error.node_unknown', ['key' => $value]));
        }
    }
}
