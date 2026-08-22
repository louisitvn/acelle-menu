<?php

declare(strict_types=1);

namespace Acelle\Menu\Controllers;

use Acelle\Menu\Dto\ManagerView;
use Acelle\Menu\Models\MenuCustomItem;
use Acelle\Menu\Requests\StoreCustomItemRequest;
use Acelle\Menu\Requests\UpdateCustomItemRequest;
use Acelle\Menu\Services\CustomItemWriter;
use Acelle\Menu\Services\MenuCatalogReader;
use Acelle\Menu\Support\LocaleChoice;
use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\Exceptions\NavContributionException;
use App\Services\Nav\NavSurface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Menu items and whole sections the admin invents.
 */
final class CustomItemController extends Controller
{
    public function __construct(
        private readonly MenuCatalogReader $reader,
        private readonly CustomItemWriter $writer,
    ) {}

    public function create(Request $request, string $surface): View
    {
        $navSurface = $this->surface($surface);
        $locale     = $this->locale($request);

        // Item or section is chosen BEFORE the form opens — two buttons, two
        // URLs — because the two do not share a field list. A radio that
        // silently rewrote half the form would be a worse answer than two honest
        // entry points, and the shape has to be fixed by the time the anchor
        // rules are built.
        $isGroup = $request->boolean('is_group');

        return $this->form(
            $request,
            $navSurface,
            $locale,
            item: null,
            isGroup: $isGroup,
            formAction: route('plugin.acelle.menu.custom.store', ['surface' => $navSurface->value]),
        );
    }

    public function store(StoreCustomItemRequest $request, string $surface): RedirectResponse
    {
        $navSurface = $this->surface($surface);

        try {
            $this->writer->create($request->toDraft(), $this->actorId($request));
        } catch (NavContributionException $e) {
            // Core refused the node the draft describes — a duplicate key, an
            // icon or url that slipped past a rule, a key this plugin does not
            // own. Every one of those has a rule in front of it, so reaching
            // here means our form and core's policy disagree: logged as the
            // defect it is, then shown to the admin, because nothing was stored
            // and there is nothing to clean up.
            Log::warning('[menu] core refused a custom node the form request accepted', [
                'surface' => $navSurface->value,
                'kind'    => $e->kind->value,
                'anchor'  => $e->anchor,
                'reason'  => $e->getMessage(),
            ]);

            throw ValidationException::withMessages(['slug' => $e->getMessage()]);
        }

        SurfaceNodes::flush();

        return $this->backToSurface($request, $navSurface, 'menu::messages.flash.saved');
    }

    public function edit(Request $request, MenuCustomItem $item): View
    {
        $navSurface = NavSurface::from((string) $item->surface);
        $locale     = $this->locale($request);

        return $this->form(
            $request,
            $navSurface,
            $locale,
            item: $item,
            // Read off the row, never off the request: an item cannot become a
            // section, and the writer refuses the attempt.
            isGroup: (bool) $item->is_group,
            formAction: route('plugin.acelle.menu.custom.update', ['item' => $item->id]),
        );
    }

    /**
     * The create and the edit screen, which are one screen.
     *
     * manager/custom/_form.blade.php already decides everything it needs from
     * `$item === null`; two near-identical actions would be two places for the
     * same field list to drift apart.
     */
    private function form(
        Request $request,
        NavSurface $surface,
        string $locale,
        ?MenuCustomItem $item,
        bool $isGroup,
        string $formAction,
    ): View {
        $payload = [
            'item'          => $item,
            'surface'       => $surface,
            'locale'        => $locale,
            'isGroup'       => $isGroup,
            'formAction'    => $formAction,
            // Every enabled language, for the "Other languages" disclosure. No
            // default-language code travels with them any more: the box that
            // matters is the shared one, which applies whatever the site default
            // is, and marking one language "Default" beside it would suggest
            // that language still has a status the shared name took away.
            'locales'       => LocaleChoice::activeLocales(),
            'anchors'       => $this->anchorChoices($this->reader->view($surface, $locale)),
        ];

        if ($this->wantsFragment($request)) {
            return view('menu::manager.custom._form', $payload);
        }

        return view('menu::manager.custom.form', $payload + ['assetVersion' => $this->assetVersion()]);
    }

    /**
     * Every live node on this surface, sections included, as the anchor select
     * renders them.
     *
     * Both kinds are offered because which kind is VALID depends on the
     * placement — "after" anchors to a sibling of the same kind, "at the end of"
     * anchors to a section — and the script narrows the list as the placement
     * changes. The server validates the pair again with NavItemExists /
     * NavGroupExists, which is what makes the no-JS path safe rather than merely
     * permissive.
     *
     * @return list<array{key: string, label: string, is_group: bool}>
     */
    private function anchorChoices(ManagerView $view): array
    {
        $anchors = [];

        foreach ($view->rows as $row) {
            $anchors[] = [
                'key' => $row->key,
                // A heading-less section is a declared state, not a blank.
                'label'    => $row->effectiveLabel ?? trans('menu::messages.tree.group_unnamed'),
                'is_group' => $row->isGroup,
            ];
        }

        return $anchors;
    }

    public function update(UpdateCustomItemRequest $request, MenuCustomItem $item): RedirectResponse
    {
        $navSurface = NavSurface::from((string) $item->surface);

        try {
            $this->writer->update($item, $request->toDraft(), $this->actorId($request));
        } catch (NavContributionException $e) {
            Log::warning('[menu] core refused an edit to a custom node the form request accepted', [
                'surface' => $navSurface->value,
                'key'     => $item->key,
                'kind'    => $e->kind->value,
                'anchor'  => $e->anchor,
                'reason'  => $e->getMessage(),
            ]);

            throw ValidationException::withMessages(['anchor_key' => $e->getMessage()]);
        }

        SurfaceNodes::flush();

        return $this->backToSurface($request, $navSurface, 'menu::messages.flash.saved');
    }

    public function destroy(Request $request, MenuCustomItem $item): RedirectResponse
    {
        $navSurface = NavSurface::from((string) $item->surface);

        $this->writer->delete($item);

        SurfaceNodes::flush();

        return $this->backToSurface($request, $navSurface, 'menu::messages.flash.deleted');
    }
}
