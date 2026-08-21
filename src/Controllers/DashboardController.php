<?php

declare(strict_types=1);

namespace Acelle\Menu\Controllers;

use App\Services\Nav\NavSurface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The entry point /rui/admin/plugins sends the admin to.
 *
 * composer.json's `extra.setting-route` points at this action, so it has to keep
 * existing and keep working. It owns no screen of its own: the Menu Manager IS
 * the per-surface page, and a dashboard that only listed one link to it would be
 * a click between the admin and the thing they came for.
 */
final class DashboardController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $surfaces = NavSurface::cases();

        // An enum with no cases cannot be declared, so this index is always
        // there; the local names it rather than indexing inline so the
        // assumption is written down. The FIRST case rather than a hard-coded
        // CustomerSidebar: when W3 adds surfaces this file needs no edit, and
        // the page it lands on renders a tab per case anyway.
        $first = $surfaces[0];

        return redirect()->route('plugin.acelle.menu.surface', ['surface' => $first->value]);
    }
}
