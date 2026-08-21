<?php

declare(strict_types=1);

namespace Acelle\Menu\Dto;

/**
 * Why a stored row is on the "Needs attention" panel.
 *
 * A closed set with one severity each and no "other" case: a state this enum
 * cannot name is a state the panel would have to render as one of the others,
 * which is precisely how a broken row starts looking like a normal one.
 */
enum AttentionKind: string
{
    /** The node a stored customisation decorates is not declared any more. */
    case OrphanOverride = 'orphan_override';

    /** The node a custom item is attached to is not declared any more. */
    case OrphanAnchor = 'orphan_anchor';

    /**
     * The stored key still works, through a `former_keys` alias.
     *
     * Amber, not red: nothing is broken today. Aliases live one major version,
     * so the customisation stops working at the next one unless it is rewritten.
     */
    case DeprecatedKey = 'deprecated_key';

    /**
     * The node is fine; the STORED ROW is not — a label map holding an array,
     * an empty pattern list, a built-in item asked to change section.
     *
     * Only reachable from a hand-edited database or a row written by an older
     * release, because every writer refuses all of it. The applier refuses such
     * a row on every render with a durable fault; this kind is what makes the
     * row CLEARABLE by the person reading the fault, which it was not while the
     * panel listed only rows whose key had vanished.
     */
    case CorruptOverride = 'corrupt_override';

    /** ERROR = broken now; WARNING = will break at the next major. */
    public function isError(): bool
    {
        // No default arm: a kind added later must answer this explicitly.
        return match ($this) {
            self::OrphanOverride, self::OrphanAnchor, self::CorruptOverride => true,
            self::DeprecatedKey                                             => false,
        };
    }

    /** The `menu::messages.*` sentence the panel prints for this kind. */
    public function messageKey(): string
    {
        return match ($this) {
            self::OrphanOverride   => 'menu::messages.attention.orphan_override',
            self::OrphanAnchor     => 'menu::messages.attention.orphan_anchor',
            self::DeprecatedKey    => 'menu::messages.attention.deprecated_key',
            self::CorruptOverride  => 'menu::messages.attention.corrupt_override',
        };
    }
}
