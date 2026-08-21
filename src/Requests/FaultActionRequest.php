<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use App\Services\Nav\NavSurface;
use Illuminate\Validation\Rule;

/**
 * The two fault actions — re-check, and mark one resolved.
 *
 * A FormRequest rather than a plain Request for the reason AdminRequest states:
 * these are WRITES, and a future route registered without the `backend`
 * middleware must not quietly accept a customer's POST. They were the only two
 * write actions in this plugin taking a bare Request, so they were the only two
 * with no second authorisation check.
 *
 * The `surface` field is what lets both redirect to the tree they were pressed
 * on: neither route carries a {surface} segment, and `redirect()->back()` lands
 * on `/` when the browser sent no referer.
 */
final class FaultActionRequest extends AdminRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'surface' => ['required', 'string', Rule::in(array_map(
                static fn (NavSurface $surface): string => $surface->value,
                NavSurface::cases(),
            ))],
        ];
    }

    public function surface(): NavSurface
    {
        // from(), not tryFrom(): the rule above has already refused anything
        // outside the enum, so a value that reaches here is a defect and a
        // ValueError naming it beats redirecting to whichever menu a default
        // would have picked.
        return NavSurface::from((string) $this->input('surface'));
    }
}
