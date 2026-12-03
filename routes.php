<?php

declare(strict_types=1);

use App\Services\Nav\NavSurface;
use Illuminate\Support\Facades\Route;

/**
 * Menu Manager routes.
 *
 * Everything lives under this plugin's own URI space, `plugins/acelle/menu`,
 * exactly as acelle/console does — the host owns `/rui/admin/*` and a plugin
 * that squats there is one core release away from a silent shadowing.
 */

// ─────────────────────────────────────────────────────────────────────────────
// Ungated assets.
//
// Both are reachable while the plugin is INACTIVE, on purpose: the icon is what
// /rui/admin/plugins renders next to the "activate" switch, and refusing it
// there would show a broken image over the control that fixes it. Neither
// serves data — one is a static SVG, the other a static script.
// ─────────────────────────────────────────────────────────────────────────────

Route::get('plugins/acelle/menu/icon.svg', function () {
    $path = storage_path('app/plugins/acelle/menu/icon.svg');

    abort_unless(file_exists($path), 404);

    return response()->file($path, [
        'Content-Type'  => 'image/svg+xml',
        'Cache-Control' => 'public, max-age=31536000',
    ]);
})->name('plugin.acelle.menu.icon');

// The stylesheet, on exactly the same terms as the script below.
//
// NOT in BUILD-SPEC §6, and it has to exist: three views link it from
// @section('head'), so without the route `route()` raises
// RouteNotFoundException and every Manager page 500s. Ungated for the same
// reason as the other two assets — it serves a static file and no data.
Route::get('plugins/acelle/menu/assets/menu-manager.css', function () {
    $path = __DIR__ . '/resources/css/menu-manager.css';

    abort_unless(file_exists($path), 404);

    return response()->file($path, [
        'Content-Type' => 'text/css',
        // The page appends the plugin version, so the URL changes on upgrade.
        'Cache-Control' => 'public, max-age=31536000',
    ]);
})->name('plugin.acelle.menu.asset.css');

Route::get('plugins/acelle/menu/assets/menu-manager.js', function () {
    $path = __DIR__ . '/resources/js/menu-manager.js';

    abort_unless(file_exists($path), 404);

    return response()->file($path, [
        'Content-Type' => 'application/javascript',
        // The page appends the plugin version as a query string, so the URL
        // changes on every upgrade and a long cache never serves last release's
        // script against this release's markup.
        'Cache-Control' => 'public, max-age=31536000',
    ]);
})->name('plugin.acelle.menu.asset.js');

// ─────────────────────────────────────────────────────────────────────────────
// The Manager itself.
//
// `plugin.active:acelle/menu` (the host's App\Http\Middleware\PluginActive) is
// what refuses every URI below while the plugin is inactive — an admin is shown
// that the Menu Manager is off, with the switch that turns it on. It has to be a
// middleware rather than a conditional route registration: the provider of an
// inactive plugin is still booted, so these routes exist either way, and a route
// that exists but is not gated would let an admin write rows the (also
// inactive) applier will never apply.
// ─────────────────────────────────────────────────────────────────────────────

Route::middleware(['web', 'not_installed', 'auth', 'backend', '2fa', 'demo_guard', 'plugin.active:acelle/menu'])
    ->prefix('plugins/acelle/menu')
    ->namespace('\Acelle\Menu\Controllers')
    // Declared BEFORE group(), because group() registers the routes as it runs:
    // a ->where() chained after it would only constrain routes registered later,
    // which is none of these.
    ->where([
        // {surface} accepts exactly the declared surface values and nothing
        // else, so the controllers can use NavSurface::from() and treat a
        // ValueError as the routing defect it would be. Built from cases()
        // rather than written out, so a surface a future release adds is
        // routable with no edit here.
        'surface' => implode('|', array_map(
            static fn (NavSurface $surface): string => preg_quote($surface->value, '/'),
            NavSurface::cases(),
        )),
        // A full 64-character identity hash. NavFaults::resolveIdentity()
        // refuses anything shorter itself since W1.1 — its prefix-matching
        // predecessor is deleted — so this is belt and braces: a malformed hash
        // now 404s at the router instead of reaching the controller and raising
        // an InvalidArgumentException the admin would see as a 500.
        'hash' => '[0-9a-f]{64}',
        'item' => '[0-9]+',
    ])
    ->group(function (): void {
        Route::get('/', 'DashboardController@index')
            ->name('plugin.acelle.menu.dashboard');

        Route::get('surface/{surface}', 'ManagerController@show')
            ->name('plugin.acelle.menu.surface');

        Route::get('node/{surface}/edit', 'NodeController@edit')
            ->name('plugin.acelle.menu.node.edit');
        Route::post('node/{surface}', 'NodeController@update')
            ->name('plugin.acelle.menu.node.update');
        Route::post('node/{surface}/reset', 'NodeController@reset')
            ->name('plugin.acelle.menu.node.reset');
        Route::post('node/{surface}/migrate', 'NodeController@migrate')
            ->name('plugin.acelle.menu.node.migrate');

        Route::post('order/{surface}', 'OrderController@store')
            ->name('plugin.acelle.menu.order.store');
        // The page's one Save order button: every scope the admin changed.
        Route::post('order/{surface}/batch', 'OrderController@storeBatch')
            ->name('plugin.acelle.menu.order.batch');

        Route::get('custom/{surface}/create', 'CustomItemController@create')
            ->name('plugin.acelle.menu.custom.create');
        Route::post('custom/{surface}', 'CustomItemController@store')
            ->name('plugin.acelle.menu.custom.store');

        Route::get('custom/item/{item}/edit', 'CustomItemController@edit')
            ->name('plugin.acelle.menu.custom.edit');
        Route::post('custom/item/{item}', 'CustomItemController@update')
            ->name('plugin.acelle.menu.custom.update');
        Route::post('custom/item/{item}/delete', 'CustomItemController@destroy')
            ->name('plugin.acelle.menu.custom.destroy');

        Route::post('faults/recheck', 'FaultController@recheck')
            ->name('plugin.acelle.menu.faults.recheck');
        Route::post('faults/{hash}/resolve', 'FaultController@resolve')
            ->name('plugin.acelle.menu.faults.resolve');
    });
