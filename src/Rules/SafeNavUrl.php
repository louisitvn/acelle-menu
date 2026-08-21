<?php

declare(strict_types=1);

namespace Acelle\Menu\Rules;

use App\Services\Nav\Exceptions\UnsafeNavUrl;
use App\Services\Nav\NavUrl;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The address is one the renderer will actually put in an href.
 *
 * Core's NavUrl is the single authority (§10.6, §12) and is applied AT RENDER
 * on whatever the url closure produced — so this rule cannot replace it and
 * does not try. What it does is make the refusal happen in the form, where the
 * admin can fix it, instead of at render, where a refused url means the item
 * silently does not appear and an UNSAFE_URL fault nobody is looking at.
 *
 * Calling core is the point: `javascript:`, `//evil.com`, `/\evil.com`,
 * "java\tscript:" and every scheme outside http/https/mailto are refused by
 * exactly the same code that will judge the stored value later. Re-deriving
 * that list here would let the form and the renderer drift apart.
 */
final class SafeNavUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail(trans('menu::messages.error.url_not_a_string'));

            return;
        }

        try {
            NavUrl::assertSafe($value, 'validation');
        } catch (UnsafeNavUrl $e) {
            // Absorbed for the same reason as UnknownNavIcon in
            // RenderableNavIcon: a refused form field is ordinary admin input,
            // never a durable contract breach.
            //
            // Core's sentence is carried through as :reason because it names the
            // SPECIFIC failure — empty, control characters, protocol-relative,
            // refused scheme — and a generic "invalid address" would leave the
            // admin guessing which of four rules they broke. It is written for a
            // developer and reads that way; that is the accepted trade for an
            // admin-actionable fault, and it is wrapped in our own sentence so
            // the field still says what the admin should do.
            $fail(trans('menu::messages.error.url_unsafe', ['reason' => $e->getMessage()]));
        }
    }
}
