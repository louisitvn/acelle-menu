<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use App\Services\Nav\NavSurface;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of every Menu Manager form request.
 *
 * The `backend` middleware already refuses a non-admin before routing reaches a
 * controller; authorize() states the same requirement a second time at the
 * layer that reads the input, so a future route registered without that
 * middleware cannot quietly accept a customer's POST.
 */
abstract class AdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        // null = nobody is signed in. `auth` middleware makes that unreachable
        // on these routes; the check is here so this class is correct on its own
        // terms rather than by reference to a route file it cannot see.
        if ($user === null) {
            return false;
        }

        return $user->can('admin_access', $user);
    }

    /**
     * The surface named by the {surface} route segment.
     *
     * from(), not tryFrom(): the route pattern already constrains the segment to
     * NavSurface::cases(), so a value that reaches here is a routing defect and
     * a ValueError naming it is the honest answer. A null-coalesced default
     * would silently edit the wrong menu.
     */
    protected function surfaceFromRoute(): NavSurface
    {
        return NavSurface::from((string) $this->route('surface'));
    }
}
