<?php

declare(strict_types=1);

namespace Acelle\Menu\Controllers;

use Acelle\Menu\Services\MenuCatalogReader;
use Acelle\Menu\Support\LocaleChoice;
use App\Services\Nav\NavSurface;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The menu tree for one surface, in one language.
 *
 * Orchestration only: resolve the surface and the language, ask the reader for
 * the view model, hand it to Blade. Every decision about what a row says lives
 * in MenuCatalogReader; every decision about how it looks lives in the template.
 */
final class ManagerController extends Controller
{
    public function __construct(private readonly MenuCatalogReader $reader) {}

    public function show(Request $request, string $surface): View
    {
        $navSurface = $this->surface($surface);
        $locale     = $this->locale($request);

        return view('menu::manager.index', [
            'view'         => $this->reader->view($navSurface, $locale),
            'surface'      => $navSurface,
            'surfaces'     => NavSurface::cases(),
            'locale' => $locale,
            // code AND name: the selector is read by a person, and the code is
            // what the field posts. activeCodes() alone was passed here once and
            // no view could render it.
            'locales' => LocaleChoice::activeLocales(),
            'assetVersion' => $this->assetVersion(),
        ]);
    }
}
