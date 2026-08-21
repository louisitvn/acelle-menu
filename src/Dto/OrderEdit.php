<?php

declare(strict_types=1);

namespace Acelle\Menu\Dto;

use App\Services\Nav\NavSurface;

/**
 * One saved ordering: the keys the admin explicitly positioned, in the order
 * they positioned them.
 *
 * This is a PARTIAL order, matching NavTree::reorder() / reorderGroups(): the
 * listed keys come first in this order and everything else follows in declared
 * order. That is the whole upgrade-stability story — an item a core release
 * adds tomorrow appends itself and needs no stored-row migration — so the DTO
 * carries a list of keys and no positions. Positions are an implementation
 * detail of the table, written densely by OverrideWriter::reorder().
 */
final class OrderEdit
{
    /**
     * @param string|null  $groupKey the group whose ITEMS are being ordered;
     *        null = the GROUPS themselves are being ordered. Two distinct
     *        operations that reach two distinct core primitives, so they are
     *        distinguished by a real null and not by an empty string that the
     *        form happens to submit.
     * @param list<string> $orderedKeys
     */
    public function __construct(
        public readonly NavSurface $surface,
        public readonly ?string $groupKey,
        public readonly array $orderedKeys,
    ) {}

    public function ordersGroups(): bool
    {
        return $this->groupKey === null;
    }
}
