<?php

declare(strict_types=1);

namespace Acelle\Menu\Rules;

use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\NavSurface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The key is a GROUP in the rendered tree.
 *
 * Used wherever core's primitive takes a group key and nothing else:
 * appendToGroup / prependToGroup / move / insertGroupAfter / insertGroupBefore.
 * Passing an item key there throws UnknownNavKey at render, so the distinction
 * is enforced at the form.
 */
final class NavGroupExists implements ValidationRule
{
    public function __construct(private readonly NavSurface $surface) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail(trans('menu::messages.error.key_not_a_string'));

            return;
        }

        // Three states, all handled: not there / there but an item / a group.
        $isGroup = SurfaceNodes::isGroup($this->surface, $value);

        if ($isGroup === null) {
            $fail(trans('menu::messages.error.anchor_unknown', ['key' => $value]));

            return;
        }

        if ($isGroup === false) {
            $fail(trans('menu::messages.error.anchor_not_a_group', ['key' => $value]));
        }
    }
}
