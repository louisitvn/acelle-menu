<?php

declare(strict_types=1);

namespace Acelle\Menu\Controllers;

use Acelle\Menu\Middleware\MenuPluginActive;
use Acelle\Menu\Support\LocaleChoice;
use App\Http\Controllers\Controller as BaseController;
use App\Model\Plugin;
use App\Services\Nav\NavSurface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * What every Menu Manager controller shares: resolving the {surface} segment,
 * resolving the language the page is about, and getting back to the tree with a
 * message.
 *
 * Nothing here decides anything — the controllers in this namespace orchestrate
 * a form request, a service and a view, and that is all any of them do.
 */
abstract class Controller extends BaseController
{
    /**
     * from(), not tryFrom(): routes.php constrains {surface} to
     * NavSurface::cases(), so a value that arrives here got past the router and
     * is a defect. A ValueError naming it beats silently editing whichever menu
     * a default would have picked.
     */
    protected function surface(string $value): NavSurface
    {
        return NavSurface::from($value);
    }

    /**
     * The language this page is about.
     *
     * An unknown `?locale=` is a 404 and not a quiet fall back to the admin's
     * own language: the heading would say one language and the field would save
     * another.
     */
    protected function locale(Request $request): string
    {
        // input(), not query(): the page carries its language in the URL and
        // every form on it posts the same value back, so a save returns the
        // admin to the language they were editing rather than to their own.
        $requested = $request->input('locale');

        $locale = LocaleChoice::resolve(is_string($requested) ? $requested : null);

        abort_if($locale === null, 404);

        return $locale;
    }

    /** The signed-in admin, as the id the writers stamp on a row. */
    protected function actorId(Request $request): int
    {
        $user = $request->user();

        // `auth` + `backend` middleware make this unreachable; naming it keeps
        // the method honest on its own terms instead of returning a 0 that would
        // land in updated_by_user_id and point at nobody.
        if ($user === null) {
            throw new \LogicException('A Menu Manager write reached a controller with no signed-in user.');
        }

        return (int) $user->id;
    }

    /**
     * The plugin's version, appended to the CSS and JS asset URLs.
     *
     * A browser that cached last release's script would otherwise run it against
     * this release's markup — the failure mode being a page that looks right and
     * whose controls quietly do the wrong thing.
     */
    protected function assetVersion(): string
    {
        $plugin = Plugin::getByName(MenuPluginActive::PLUGIN);

        // The `menu.active` middleware 404s a missing or inactive plugin before
        // any action runs, so reaching here means the row is there. Naming that
        // beats `?->version ?? '0'`, which would dress a genuinely impossible
        // state up as a version number.
        if ($plugin === null) {
            throw new \LogicException(
                'The Menu Manager rendered a page while its own plugin row was missing; the '
                . 'menu.active middleware should have refused the request.',
            );
        }

        return (string) $plugin->version;
    }

    /**
     * Is this the side panel asking for the bare form, or a browser asking for a
     * whole page?
     *
     * Both are real entry points and neither is a fallback: McSidePanel fetches
     * with `X-Requested-With: XMLHttpRequest` and injects the fragment, while the
     * same URL typed, opened in a new tab, or reached with JavaScript off must
     * answer with a full admin page. That is what makes every Edit link on the
     * tree a real link rather than a hook for a script.
     */
    protected function wantsFragment(Request $request): bool
    {
        return $request->ajax();
    }

    protected function backToSurface(Request $request, NavSurface $surface, string $messageKey): RedirectResponse
    {
        $request->session()->flash('alert-success', trans($messageKey));

        return redirect()->route('plugin.acelle.menu.surface', [
            'surface' => $surface->value,
            'locale'  => $this->locale($request),
        ]);
    }
}
