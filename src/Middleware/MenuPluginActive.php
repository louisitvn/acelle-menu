<?php

declare(strict_types=1);

namespace Acelle\Menu\Middleware;

use App\Model\Plugin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every Menu Manager page 404s while the plugin is inactive.
 *
 * The plugin's ServiceProvider is booted even when the plugin row says
 * "inactive" (docs/plugin/SOURCE_OF_TRUTH.md, "Why inactive plugins can still
 * affect the app"), so `loadRoutesFrom()` has already registered these URIs by
 * the time anyone asks for one. This middleware is therefore the ONLY thing
 * standing between an inactive plugin and a working admin UI writing rows that
 * the (also inactive) OverrideApplier will never apply.
 *
 * Deliberately NOT a copy of acelle/console's ConsolePluginActive: that one
 * wraps the lookup in `catch (\Throwable) { $active = false; }`, which turns a
 * broken `plugins` table, a dead database connection and a genuinely disabled
 * plugin into the same 404. A missing plugins table must reach the error
 * handler with its stack trace — the admin needs to know the difference between
 * "this feature is off" and "this installation is broken".
 */
final class MenuPluginActive
{
    public const PLUGIN = 'acelle/menu';

    public function handle(Request $request, Closure $next): Response
    {
        // null is a REAL state, not corruption: the plugin's files (and hence
        // its provider, and hence these routes) can be on disk while the row
        // that records the install has been deleted. Treated exactly like an
        // inactive plugin, which is what the admin sees on /rui/admin/plugins.
        $plugin = Plugin::getByName(self::PLUGIN);

        abort_unless($plugin !== null && $plugin->isActive(), 404);

        return $next($request);
    }
}
