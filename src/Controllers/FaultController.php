<?php

declare(strict_types=1);

namespace Acelle\Menu\Controllers;

use Acelle\Menu\Requests\FaultActionRequest;
use App\Services\Nav\NavFaults;
use App\Services\Nav\NavSurface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * The two things an admin can do about a nav fault from this UI.
 *
 * Both are core's operations, called — this plugin owns no fault storage and no
 * fault taxonomy (§12). It owns the buttons.
 */
final class FaultController extends Controller
{
    /**
     * Re-run the integrity check core already ships as `php artisan nav:verify`.
     *
     * `--close-resolved` is passed on purpose. Without it the button can only
     * ever report and never clear, so a fault fixed weeks ago would sit in the
     * panel forever and the panel would stop meaning anything. The flag is safe
     * to hand an admin because closeMissing() refuses to touch a kind a build
     * cannot reproduce — a render-only fault is never closed by a run that
     * rendered nothing.
     *
     * THAT SAFETY IS A PROPERTY OF NavFaultKind::isBuildReproducible(), not of
     * this button, and it held only by luck until W1.1: NavItemUnavailable was
     * filed as MISSING_TARGET, which IS build-reproducible, so this button closed
     * a fault that was still dropping an item from every customer's sidebar. If a
     * future kind is raised from a render path, it must answer false there — see
     * the doctrine on the enum. Nothing here needs to change for it; that is the
     * point of keeping the rule in one place.
     */
    public function recheck(FaultActionRequest $request): RedirectResponse
    {
        $exitCode = Artisan::call('nav:verify', ['--close-resolved' => true]);

        // Total over the two states the command documents. A third value is a
        // command that changed under us, and it says so instead of being read as
        // a pass or a fail.
        $messageKey = match ($exitCode) {
            0 => 'menu::messages.flash.recheck_clean',
            1 => 'menu::messages.flash.recheck_failed',
            default => throw new \LogicException(
                "php artisan nav:verify exited with {$exitCode}, which is neither its documented "
                . 'success (0) nor its documented failure (1).',
            ),
        };

        // The command's own output is the detail behind the banner; the banner
        // itself only says which of the two happened.
        Log::info('[menu] menu integrity re-checked from the Menu Manager', [
            'exit_code' => $exitCode,
            'output'    => Artisan::output(),
        ]);

        $request->session()->flash(
            $exitCode === 0 ? 'alert-success' : 'alert-warning',
            trans($messageKey),
        );

        return $this->backToTree($request, $request->surface());
    }

    /**
     * Close one fault because a human says it is dealt with.
     *
     * EXACTLY ONE ROW. NavFaults::resolveIdentity() matches the whole
     * 64-character identity and refuses a prefix outright; its predecessor,
     * resolveByOperator(), took either an identity OR a whole NavFaultKind and
     * matched with `like $selector.'%'`, so a short hash from a UI could close
     * more rows than the admin clicked on. That method is gone from core, not
     * deprecated. The route's {hash} constraint stays as belt and braces.
     */
    public function resolve(FaultActionRequest $request, string $hash): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            throw new \LogicException('A fault was resolved with no signed-in user; the auth middleware should have refused the request.');
        }

        $resolved = NavFaults::resolveIdentity($hash, (string) $user->email);

        // false is a real answer, not a failure to report: the fault was already
        // closed, or it reopened under a different identity between the page
        // rendering and the click. Saying so beats a success banner over a list
        // that did not change.
        $request->session()->flash(
            $resolved ? 'alert-success' : 'alert-warning',
            $resolved
                ? trans('menu::messages.flash.fault_resolved')
                : trans('menu::messages.flash.fault_already_resolved'),
        );

        return $this->backToTree($request, $request->surface());
    }

    /**
     * Back to the tree these buttons were pressed on.
     *
     * A named route, never redirect()->back(): neither of these routes carries a
     * {surface} segment, and a POST whose browser sent no referer would land the
     * admin on the application root with a flash message about a page they can
     * no longer see.
     */
    private function backToTree(Request $request, NavSurface $surface): RedirectResponse
    {
        return redirect()->route('plugin.acelle.menu.surface', [
            'surface' => $surface->value,
            'locale'  => $this->locale($request),
        ]);
    }
}
