<?php

declare(strict_types=1);

namespace Acelle\Menu\Dto;

use App\Model\NavFault;
use App\Services\Nav\NavSurface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Everything one Menu Manager page needs, resolved once.
 *
 * `$rows` is the WHOLE declared menu, in the order the customer sees it,
 * including nodes that are hidden — from the plan, from a permission, or by the
 * administrator. Items hidden by plan or permission are listed because their
 * `visible` predicate is never invoked anywhere in this plugin; that is the one
 * capability the design bought by keeping authorisation out of the builder.
 */
final class ManagerView
{
    /**
     * @param list<ManagerRow>            $rows      groups each followed by their items
     * @param list<AttentionRow>          $attention stored rows that no longer line up
     * @param Collection<int, NavFault>   $faults    core's open fault rows an admin can act on, worst first
     *                                               (NavFault::unresolvedOperatorActionable())
     * @param int                         $openFaultCount NavFaults::openOperatorActionableCount(), across every surface
     * @param list<string>                $liveKeys  every key this surface declares — the
     *                                               "Migrate to…" select's options
     */
    public function __construct(
        public readonly NavSurface $surface,
        public readonly string $locale,
        public readonly array $rows,
        public readonly array $attention,
        public readonly Collection $faults,
        public readonly int $openFaultCount,
        public readonly array $liveKeys,
    ) {
    }

    public function hasAttention(): bool
    {
        return $this->attention !== [] || $this->faults->isNotEmpty();
    }

    /**
     * Every contributor OTHER than this plugin that has hidden something on this
     * surface, deduped, in the order the rows mention them.
     *
     * This used to be `hasHiddenByOther(): bool`, driving a permanent note that
     * said such an entry could be neither attributed nor restored from here.
     * Both halves of that sentence are now false: `CatalogRow.hidden_by` names
     * the contributor, and the Menu Manager runs last, so its unhide() reverses
     * the hide. The note is gone and each affected ROW carries an amber chip
     * naming its hider instead — which is what design §8.4 point 6 asked for and
     * what the pre-tombstone API could not deliver.
     *
     * @return list<string>
     */
    public function hiddenByOtherContributors(): array
    {
        $who = [];

        foreach ($this->rows as $row) {
            foreach ($row->hiddenByOthers() as $slug) {
                $who[$slug] = true;
            }
        }

        return array_keys($who);
    }
}
