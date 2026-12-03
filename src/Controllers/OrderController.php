<?php

declare(strict_types=1);

namespace Acelle\Menu\Controllers;

use Acelle\Menu\Requests\BatchOrderRequest;
use Acelle\Menu\Requests\OrderRequest;
use Acelle\Menu\Services\OverrideWriter;
use Acelle\Menu\Support\SurfaceNodes;
use Illuminate\Http\RedirectResponse;

/**
 * One saved ordering — of the items inside a section, or of the sections
 * themselves.
 *
 * There is exactly one POST per save. Reordering never fires a request per
 * drag: a half-applied order is a menu nobody asked for and no way to tell
 * whether the last drag landed.
 */
final class OrderController extends Controller
{
    public function __construct(private readonly OverrideWriter $writer) {}

    public function store(OrderRequest $request, string $surface): RedirectResponse
    {
        $this->writer->reorder($request->toDto(), $this->actorId($request));

        SurfaceNodes::flush();

        return $this->backToSurface($request, $this->surface($surface), 'menu::messages.flash.order_saved');
    }

    /**
     * Every order the admin changed on the page, in one request — the page's
     * Save order button. Only changed scopes arrive (BatchOrderRequest), and they
     * are written all or nothing.
     */
    public function storeBatch(BatchOrderRequest $request, string $surface): RedirectResponse
    {
        $this->writer->reorderMany($request->toDtos(), $this->actorId($request));

        SurfaceNodes::flush();

        return $this->backToSurface($request, $this->surface($surface), 'menu::messages.flash.order_saved');
    }
}
