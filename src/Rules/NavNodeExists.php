<?php

declare(strict_types=1);

namespace Acelle\Menu\Rules;

use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\NavSurface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The key is in the tree as the OverrideApplier will find it on the next
 * render — every contributor applied.
 *
 * This is the rule for an ANCHOR. Anchoring to a key nothing declares is not a
 * matter of taste: NavTree::insertAfter() throws UnknownNavKey, the applier
 * records MISSING_TARGET and the item never appears. Refusing it here means the
 * admin learns at the moment they choose, in a form field, instead of from a
 * fault row after the fact.
 *
 * A HIDDEN anchor is accepted, and that is the right answer rather than a gap:
 * a tombstoned node is still in the tree, insertAfter() still finds it, and the
 * new entry lands beside it. Both are simply not rendered until the hide lifts.
 *
 * Since the tombstone made every declared node reachable, this differs from
 * {@see NavNodeKnown} in one case only — a custom entry the admin has DISABLED,
 * which is stored but contributes to no tree and therefore cannot be anchored to.
 */
final class NavNodeExists implements ValidationRule
{
    public function __construct(private readonly NavSurface $surface) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail(trans('menu::messages.error.key_not_a_string'));

            return;
        }

        if (!SurfaceNodes::known($this->surface, $value)) {
            $fail(trans('menu::messages.error.anchor_unknown', ['key' => $value]));
        }
    }
}
