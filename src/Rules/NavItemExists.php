<?php

declare(strict_types=1);

namespace Acelle\Menu\Rules;

use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\NavSurface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The key is an ITEM in the rendered tree — not a group.
 *
 * Not in BUILD-SPEC §5.2, and it has to be: `NavTree::insertAfter()` and
 * `insertBefore()` are `insertRelativeToItem()`, so a group key handed to them
 * throws UnknownNavKey even though the group plainly exists. The spec's
 * `NavNodeExists` alone would accept "put my new item after the Audience
 * SECTION", which core cannot express — the item forms of before/after anchor
 * on a sibling item, and the group forms are separate methods.
 */
final class NavItemExists implements ValidationRule
{
    public function __construct(private readonly NavSurface $surface) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail(trans('menu::messages.error.key_not_a_string'));

            return;
        }

        $isGroup = SurfaceNodes::isGroup($this->surface, $value);

        if ($isGroup === null) {
            $fail(trans('menu::messages.error.anchor_unknown', ['key' => $value]));

            return;
        }

        if ($isGroup === true) {
            $fail(trans('menu::messages.error.anchor_not_an_item', ['key' => $value]));
        }
    }
}
