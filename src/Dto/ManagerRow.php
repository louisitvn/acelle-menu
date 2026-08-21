<?php

declare(strict_types=1);

namespace Acelle\Menu\Dto;

use Acelle\Menu\Nav\OverrideApplier;

/**
 * One node as the Manager UI draws it: what the application declares, merged
 * with what the administrator stored about it.
 *
 * Built from a `CatalogRow` — never from the plugin's own idea of what the menu
 * contains. There is no second list of menu items anywhere, so an item a core
 * release adds tomorrow appears in this UI on the same deploy with no change
 * here.
 */
final class ManagerRow
{
    /**
     * @param string|null   $parentKey      null for a group: it has no parent, it IS one
     * @param string|null   $labelKey       null for the two label-less groups (home, api)
     * @param string|null   $declaredLabel  what the node says with no override — the
     *                                      "Originally: …" line under a renamed node
     * @param string|null   $effectiveLabel what it says on the customer's screen today
     * @param string|null   $icon           null for a group: a group declares no icon
     * @param string|null   $gateSentence   core's own sentence, rendered verbatim. Null
     *                                      for a group, which carries no visibility
     *                                      predicate at all (invariant I1) — the UI
     *                                      prints "shown when any item inside is visible".
     * @param list<string>  $active         the highlight patterns in force
     * @param string        $source         'core', a plugin slug, or this plugin's slug
     * @param bool          $editableActive core items' highlight patterns are read-only
     *                                      (ruling D5) and core enforces it in
     *                                      NavTree::set(); this only drives the UI
     * @param list<string>  $hiddenBy       every contributor that has tombstoned this
     *                                      node, in chain order — read straight off
     *                                      `CatalogRow.hidden_by`. [] = nobody hid it.
     *                                      Since core's hide() tombstones rather than
     *                                      deletes, a hide made by a PLUGIN is named
     *                                      here and is reversible from this UI: the
     *                                      Menu Manager runs at ADMIN_OVERRIDE, last,
     *                                      so its unhide() is the final word.
     * @param bool          $deprecatedKey  the stored row's key resolves through an alias
     * @param int|null      $overrideId     the acelle_menu_overrides row, when there is one
     * @param int|null      $customItemId   the acelle_menu_custom_items row, when this is one
     * @param bool          $inHiddenSection this ITEM's own section is tombstoned, so the
     *                                      item does not render however visible it looks.
     *                                      DERIVED FOR DISPLAY ONLY, never stored and
     *                                      never a tombstone: core deliberately does not
     *                                      stamp the children of a hidden group, because
     *                                      stamping them would leave them behind when the
     *                                      group is un-hidden. Always false on a group —
     *                                      a group's own hide is `hiddenBy`.
     */
    public function __construct(
        public readonly bool $isGroup,
        public readonly string $key,
        public readonly ?string $parentKey,
        public readonly string $groupKey,
        public readonly ?string $labelKey,
        public readonly ?string $declaredLabel,
        public readonly ?string $effectiveLabel,
        public readonly ?string $icon,
        public readonly ?string $gateSentence,
        public readonly array $active,
        public readonly string $source,
        public readonly bool $editableActive,
        public readonly array $hiddenBy,
        public readonly bool $renamed,
        public readonly bool $moved,
        public readonly bool $isCustom,
        public readonly bool $deprecatedKey,
        public readonly ?int $overrideId,
        public readonly ?int $customItemId,
        public readonly bool $inHiddenSection = false,
    ) {
    }

    /** Is this node off the customer's menu, whoever took it off? */
    public function hidden(): bool
    {
        return $this->hiddenBy !== [];
    }

    /**
     * Will the customer see this node — for ANY reason, its own or its section's?
     *
     * The question the tree row actually needs, and the reason it is not just
     * hidden(): with a section tombstoned, every item inside it kept saying
     * "Always visible" while none of them rendered. An anomaly reading as a
     * normal row, which is the class of thing this project's rules single out.
     *
     * NOT folded into hidden(), and not folded into hiddenBy either. hidden()
     * means "somebody took THIS node off", which is what the grey/amber badges
     * attribute and what unhideable() is keyed to — un-hiding this item would
     * not bring back its hidden parent, so the two must stay separate answers.
     */
    public function offMenu(): bool
    {
        return $this->hidden() || $this->inHiddenSection;
    }

    /** Did the administrator hide it themselves, through this plugin? */
    public function hiddenByAdmin(): bool
    {
        return in_array(OverrideApplier::SLUG, $this->hiddenBy, true);
    }

    /**
     * The OTHER contributors that hid it — the names the amber chip prints.
     *
     * @return list<string>
     */
    public function hiddenByOthers(): array
    {
        return array_values(array_filter(
            $this->hiddenBy,
            static fn (string $who): bool => $who !== OverrideApplier::SLUG,
        ));
    }

    /**
     * May the admin put it back?
     *
     * ANY hide, not only their own. This plugin registers at
     * NavPriority::ADMIN_OVERRIDE and therefore runs after every structural
     * contribution, so its NavTree::unhide() lifts every tombstone on the node
     * — which is exactly the authority design §8.4 point 6 promises the admin
     * and which the pre-tombstone API could not deliver.
     */
    public function unhideable(): bool
    {
        return $this->hidden();
    }
}
