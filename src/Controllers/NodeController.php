<?php

declare(strict_types=1);

namespace Acelle\Menu\Controllers;

use Acelle\Menu\Exceptions\InvalidEdit;
use Acelle\Menu\Requests\MigrateNodeRequest;
use Acelle\Menu\Requests\ResetNodeRequest;
use Acelle\Menu\Requests\UpdateNodeRequest;
use Acelle\Menu\Services\MenuCatalogReader;
use Acelle\Menu\Services\OverrideWriter;
use Acelle\Menu\Support\LocaleChoice;
use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\NavKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Edits to a node the application already declares: hide, rename, re-icon,
 * move, reset, and repair a customisation whose target is gone.
 */
final class NodeController extends Controller
{
    public function __construct(
        private readonly MenuCatalogReader $reader,
        private readonly OverrideWriter $writer,
    ) {}

    /** The side panel for one node. */
    public function edit(Request $request, string $surface): View
    {
        $navSurface = $this->surface($surface);
        $locale     = $this->locale($request);

        $key = $request->query('key');

        abort_unless(is_string($key) && $key !== '', 400);

        $view = $this->reader->view($navSurface, $locale);

        $row = null;

        foreach ($view->rows as $candidate) {
            if ($candidate->key === $key) {
                $row = $candidate;

                break;
            }
        }

        // A key with no row is an ORPHAN customisation, and this form is not
        // where it is dealt with: there is no declared node to show a label,
        // icon or gate sentence for. The "Needs attention" panel owns that case
        // and offers the two things that can actually be done — migrate the
        // customisation onto a live key, or delete it.
        abort_if($row === null, 404);

        // What the admin STORED, which is a different question from what the
        // menu renders. null = they have never edited this node, so every field
        // below opens empty rather than pre-filled with the declared values —
        // pre-filling them would store a copy of the built-in wording and turn
        // an untouched node into a customised one on the first save.
        $override = $this->reader->storedOverride($navSurface, $row->key);

        $payload = [
            'row'           => $row,
            'surface'       => $navSurface,
            'locale'        => $locale,
            'view'          => $view,
            // Every enabled language, for the "Other languages" disclosure. No
            // default-language code travels with them any more: the box that
            // matters is the shared one, which applies whatever the site default
            // is, and marking one language "Default" beside it would suggest
            // that language still has a status the shared name took away.
            'locales'       => LocaleChoice::activeLocales(),
            // The STORED visibility instruction, spelled as the form spells it.
            // Derived from the stored row and NEVER from the tree: a stored
            // "shown" whose hider has since been disabled looks identical to
            // "no opinion" in the tree, and reading it from there would let the
            // next save silently erase it.
            'visibility'    => $this->visibilityOf($override),
            'labels'        => $override === null ? [] : ($override->label_override ?? []),
            'iconOverride'  => $override === null ? null : $override->icon_override,
            'movedTo'       => $override === null ? null : $override->moved_to_group,
            'groups'        => $this->groupChoices($view),
            // A built-in item's key names the section it lives in, and the
            // platform enforces that at render — so "Move to section" is
            // offered only where it can actually work. The rule itself is
            // core's: NavTree::itemKeyFitsGroup().
            'movable' => !$row->isGroup && NavKey::isPlugin($row->key),
        ];

        // The side panel asks for the bare partial; a browser gets the whole
        // page. Same form either way — manager/edit.blade.php only wraps it.
        if ($this->wantsFragment($request)) {
            return view('menu::manager._node_form', $payload);
        }

        return view('menu::manager.edit', $payload + ['assetVersion' => $this->assetVersion()]);
    }

    /**
     * The stored visibility instruction as one of UpdateNodeRequest::VISIBILITY.
     *
     * Total over the tri-state, no default arm: a fourth value would be a column
     * that changed shape under this form, and it says so rather than opening on
     * "inherit" and quietly discarding whatever was stored on the next save.
     */
    private function visibilityOf(?\Acelle\Menu\Models\MenuOverride $override): string
    {
        // null row = the admin has never edited this node at all, which is the
        // same instruction as a stored NULL: leave it to whoever declared it.
        return match ($override === null ? null : $override->is_hidden) {
            null    => 'inherit',
            true    => 'hidden',
            false   => 'shown',
        };
    }

    /**
     * The sections an item can be moved into, as the select renders them.
     *
     * Read off the Manager's own rows rather than the rendered tree, so a
     * section the admin has hidden is still offered: moving an item into a
     * hidden section hides it too, which is a thing an admin may legitimately
     * want and which the field's own help text says out loud.
     *
     * @return list<array{key: string, label: string}>
     */
    private function groupChoices(\Acelle\Menu\Dto\ManagerView $view): array
    {
        $groups = [];

        foreach ($view->rows as $row) {
            if (!$row->isGroup) {
                continue;
            }

            $groups[] = [
                'key' => $row->key,
                // A null label is the declared state of a heading-less section,
                // not a missing value — it still needs a name in a select.
                'label' => $row->effectiveLabel ?? trans('menu::messages.tree.group_unnamed'),
            ];
        }

        return $groups;
    }

    public function update(UpdateNodeRequest $request, string $surface): RedirectResponse
    {
        $navSurface = $this->surface($surface);
        $edit       = $request->toDto();

        try {
            $this->writer->apply($edit, $this->actorId($request));
        } catch (InvalidEdit $e) {
            // The form request is the primary validation and every invariant the
            // writer guards has a rule in front of it. Landing here therefore
            // means the two disagree — a defect in this plugin, not admin error
            // — so it is logged as one before being shown as a field message.
            // Nothing was written: the writer refuses before it stores.
            Log::warning('[menu] the override writer refused an edit the form request accepted', [
                'surface' => $navSurface->value,
                'key'     => $edit->key,
                'reason'  => $e->getMessage(),
            ]);

            throw ValidationException::withMessages(['key' => $e->getMessage()]);
        }

        // The next validation in this request would otherwise answer from a tree
        // built before this write. Nothing else reads it after a redirect, but a
        // test that saves and re-reads in one process does.
        SurfaceNodes::flush();

        return $this->backToSurface($request, $navSurface, 'menu::messages.flash.saved');
    }

    /** Delete the stored customisation; the node returns to what it declares. */
    public function reset(ResetNodeRequest $request, string $surface): RedirectResponse
    {
        $this->writer->reset($request->surface(), $request->key());

        SurfaceNodes::flush();

        return $this->backToSurface($request, $this->surface($surface), 'menu::messages.flash.reset');
    }

    /** Repair an orphan: move the customisation onto the key that replaced it. */
    public function migrate(MigrateNodeRequest $request, string $surface): RedirectResponse
    {
        $navSurface = $this->surface($surface);

        try {
            $this->writer->migrateKey(
                $navSurface,
                $request->from(),
                $request->to(),
                $this->actorId($request),
            );
        } catch (InvalidEdit $e) {
            Log::warning('[menu] the override writer refused a key migration the form request accepted', [
                'surface' => $navSurface->value,
                'from'    => $request->from(),
                'to'      => $request->to(),
                'reason'  => $e->getMessage(),
            ]);

            throw ValidationException::withMessages(['to' => $e->getMessage()]);
        }

        SurfaceNodes::flush();

        $request->session()->flash('alert-success', trans('menu::messages.flash.migrated', [
            'key' => $request->to(),
        ]));

        return redirect()->route('plugin.acelle.menu.surface', [
            'surface' => $navSurface->value,
            'locale'  => $this->locale($request),
        ]);
    }
}
