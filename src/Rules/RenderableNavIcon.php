<?php

declare(strict_types=1);

namespace Acelle\Menu\Rules;

use App\Services\Nav\Exceptions\UnknownNavIcon;
use App\Services\Nav\NavIcons;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The icon name renders — as an `mc-icon` bespoke SVG or as a shape-valid
 * Material Symbols ligature.
 *
 * Core owns the policy (§12: "URL / icon / key / attribute policy — core"), so
 * this rule CALLS it rather than restating it. Restating it would mean the
 * admin form and the renderer could disagree after a core release adds an icon.
 */
final class RenderableNavIcon implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail(trans('menu::messages.error.icon_not_a_string'));

            return;
        }

        try {
            NavIcons::assertRenderable($value, 'validation');
        } catch (UnknownNavIcon $e) {
            // The ONE absorbed failure mode, and the reason it is absorbed: an
            // admin typing a name that does not render is ordinary form input,
            // not a contract breach by a contributor. Nothing is logged and no
            // nav fault is recorded — a rejected form field never reached the
            // menu, so there is nothing durable to report. Any other throwable
            // out of core's policy is a real defect and propagates untouched.
            $fail(trans('menu::messages.error.icon_unknown', ['icon' => $value]));
        }
    }
}
