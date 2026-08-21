<?php

declare(strict_types=1);

namespace Acelle\Menu\Dto;

use Acelle\Menu\Nav\Placement;
use App\Services\Nav\NavSurface;

/**
 * A menu node the admin is creating or editing — an ITEM or a whole SECTION.
 *
 * Two named constructors rather than one with eight nullable arguments. The
 * null-column contract of the table (a group carries no icon, no url, no target
 * and no highlight patterns, because NavShapes gives a group none of those
 * fields) is expressed here in types, so a caller cannot build a "group with an
 * icon" that only fails later inside NavTree::assertWellFormed.
 */
final class CustomItemDraft
{
    public const URL_INTERNAL = 'internal';
    public const URL_EXTERNAL = 'external';

    /** `route` is deliberately absent — BUILD-SPEC §11, deferred with its reason. */
    public const URL_KINDS = [self::URL_INTERNAL, self::URL_EXTERNAL];

    public const TARGET_SELF  = 'self';
    public const TARGET_BLANK = 'blank';

    public const TARGETS = [self::TARGET_SELF, self::TARGET_BLANK];

    /**
     * The highlight pattern an OFF-SITE link carries.
     *
     * A link to another website is never the current page of this application,
     * so no pattern over this application's paths means anything for it — and
     * asking the admin to invent one was a hard stop on the most obvious custom
     * entry there is. Core will not accept an item with no pattern at all
     * (NavTree::assertWellFormed refuses `active` and `active_routes` both
     * empty), so the honest answer is one pattern that CANNOT match:
     * NavRenderer compares patterns against the request path with
     * Request::is(), and a request path never contains a '#'.
     *
     * Only supplied when the admin left the field empty; patterns they DID type
     * for an external link are stored and honoured as typed.
     */
    public const NEVER_HIGHLIGHTS = '#external';

    /**
     * @param array<string, string> $labels       locale => literal label
     * @param list<string>|null     $activePatterns null only for a group
     */
    private function __construct(
        public readonly NavSurface $surface,
        public readonly bool $isGroup,
        public readonly string $slug,
        public readonly Placement $placement,
        public readonly string $anchorKey,
        public readonly array $labels,
        public readonly ?string $icon,
        public readonly ?string $urlKind,
        public readonly ?string $urlValue,
        public readonly ?string $target,
        public readonly ?array $activePatterns,
        public readonly bool $enabled,
    ) {}

    /**
     * @param array<string, string> $labels
     * @param list<string>          $activePatterns at least one; an item that
     *        highlights on nothing is legal in the shape but is never what an
     *        admin means, and StoreCustomItemRequest requires one.
     */
    public static function item(
        NavSurface $surface,
        string $slug,
        Placement $placement,
        string $anchorKey,
        array $labels,
        string $icon,
        string $urlKind,
        string $urlValue,
        string $target,
        array $activePatterns,
        bool $enabled,
    ): self {
        return new self(
            surface: $surface,
            isGroup: false,
            slug: $slug,
            placement: $placement,
            anchorKey: $anchorKey,
            labels: $labels,
            icon: $icon,
            urlKind: $urlKind,
            urlValue: $urlValue,
            target: $target,
            activePatterns: $activePatterns,
            enabled: $enabled,
        );
    }

    /**
     * @param array<string, string> $labels
     */
    public static function group(
        NavSurface $surface,
        string $slug,
        Placement $placement,
        string $anchorKey,
        array $labels,
        bool $enabled,
    ): self {
        return new self(
            surface: $surface,
            isGroup: true,
            slug: $slug,
            placement: $placement,
            anchorKey: $anchorKey,
            labels: $labels,
            // Not "unknown" and not "to be filled in later": a section declares
            // none of these fields at all, and writing one would build a node
            // NavTree::assertWellFormed rejects.
            icon: null,
            urlKind: null,
            urlValue: null,
            target: null,
            activePatterns: null,
            enabled: $enabled,
        );
    }
}
