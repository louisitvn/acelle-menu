<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use Acelle\Menu\Models\MenuCustomItem;
use App\Services\Nav\NavSurface;

/**
 * Editing a custom item or section the admin created earlier.
 *
 * Neither the identifier nor the shape is submitted. Both are read off the row:
 * changing the identifier would orphan every override, ordering row and anchor
 * that names it, and turning an item into a section is a different node, not an
 * edit to this one. Deleting and re-creating is the honest way to do either,
 * and it is the way that shows the admin what it costs.
 */
final class UpdateCustomItemRequest extends CustomItemFormRequest
{
    public function surface(): NavSurface
    {
        // from(), not tryFrom(): a stored surface value the enum does not know
        // is a corrupt row — a surface a release removed — and a ValueError
        // naming it is the only honest answer. The "Needs attention" panel is
        // where such a row is meant to be dealt with, not this form.
        return NavSurface::from((string) $this->item()->surface);
    }

    public function isGroup(): bool
    {
        return (bool) $this->item()->is_group;
    }

    public function slug(): string
    {
        return MenuCustomItem::slugForKey((string) $this->item()->key);
    }

    public function item(): MenuCustomItem
    {
        $item = $this->route('item');

        // Route model binding has already run (SubstituteBindings is in the
        // `web` group, ahead of controller resolution), so anything else here is
        // a routing defect rather than a missing record — a missing record is a
        // 404 the binder itself raises.
        if (!$item instanceof MenuCustomItem) {
            throw new \LogicException('UpdateCustomItemRequest expects the {item} route segment to be bound to a MenuCustomItem.');
        }

        return $item;
    }

    /**
     * No rules, because the field is not submitted.
     *
     * @return array<int, mixed>
     */
    protected function slugRules(): array
    {
        return [];
    }
}
