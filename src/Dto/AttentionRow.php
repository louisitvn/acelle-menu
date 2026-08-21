<?php

declare(strict_types=1);

namespace Acelle\Menu\Dto;

use Illuminate\Support\Carbon;

/**
 * One row of the "Needs attention" panel: a stored customisation that no longer
 * lines up with what the application declares.
 *
 * NOTHING HERE AUTO-HEALS. Each row offers the admin two decisions — migrate
 * the customisation onto the node that replaced it, or delete it — and the
 * plugin makes neither of them on their behalf. The one thing the applier does
 * decide for itself is when a row has STOPPED being broken (the key came back),
 * because leaving the sentence "the menu no longer declares this" on screen
 * about a node that is on the menu is a panel that lies.
 */
final class AttentionRow
{
    /**
     * @param string      $key         the key as the admin's row spells it
     * @param string|null $currentKey  DeprecatedKey: the key it resolves to today.
     *                                 Null for the orphan kinds, where nothing answers
     *                                 to the stored key at all — a real absence, not an
     *                                 unfilled field.
     * @param string|null $anchorKey   OrphanAnchor: the anchor that vanished. Null for
     *                                 the other kinds, which name no anchor.
     * @param Carbon|null $since       when the applier first could not resolve it. Null
     *                                 when no customer page has rendered since the
     *                                 upgrade that broke it — the Manager detects the
     *                                 breakage from the catalog without waiting for a
     *                                 render, and says "since" nothing rather than
     *                                 inventing a date.
     * @param int|null    $overrideId  the acelle_menu_overrides row, when this is one
     * @param int|null    $customItemId the acelle_menu_custom_items row, when this is one
     * @param string|null $reason      CorruptOverride: WHICH promise the stored row
     *                                 breaks, in the admin's words. Null for every
     *                                 other kind, whose sentence is complete without
     *                                 one — not an unfilled field.
     */
    public function __construct(
        public readonly AttentionKind $kind,
        public readonly string $key,
        public readonly ?string $currentKey,
        public readonly ?string $anchorKey,
        public readonly bool $isGroup,
        public readonly ?Carbon $since,
        public readonly ?int $overrideId,
        public readonly ?int $customItemId,
        public readonly ?string $reason = null,
    ) {
    }
}
