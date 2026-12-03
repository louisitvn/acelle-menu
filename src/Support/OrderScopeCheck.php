<?php

declare(strict_types=1);

namespace Acelle\Menu\Support;

use App\Services\Nav\NavSurface;

/**
 * May these keys be ordered in this scope? The one answer both order requests
 * give — OrderRequest (one scope, and the no-JS single-step move) and
 * BatchOrderRequest (every scope the admin changed, saved together).
 *
 * A scope is the SECTIONS of the surface ($groupKey null) or the ENTRIES of one
 * section. Every key must belong to it: a section among the sections, an entry
 * of that very section among its entries. Moving an entry to another section is
 * a different stored decision (`moved_to_group`, the edit form), and an order
 * that smuggled one in would make two stored states look like one.
 *
 * Read off the tree as built (SurfaceNodes) — hidden nodes included, since a
 * hidden node keeps its place and can be ordered like any other.
 */
final class OrderScopeCheck
{
    /**
     * @param  list<string> $keys
     * @return array{group: list<string>, keys: list<string>}
     *         messages about the scope itself (the section named is not one)
     *         and about the keys; both empty when the order may be saved
     */
    public static function errors(NavSurface $surface, ?string $groupKey, array $keys): array
    {
        $errors = ['group' => [], 'keys' => []];

        if (count(array_unique($keys)) !== count($keys)) {
            $errors['keys'][] = trans('menu::messages.error.order_duplicate_key');

            return $errors;
        }

        if ($groupKey === null) {
            foreach ($keys as $key) {
                if (SurfaceNodes::isGroup($surface, $key) !== true) {
                    $errors['keys'][] = trans('menu::messages.error.order_not_a_group', ['key' => $key]);
                }
            }

            return $errors;
        }

        $canonicalGroup = SurfaceNodes::canonical($surface, $groupKey);

        if ($canonicalGroup === null || SurfaceNodes::isGroup($surface, $groupKey) !== true) {
            $errors['group'][] = trans('menu::messages.error.anchor_not_a_group', ['key' => $groupKey]);

            return $errors;
        }

        foreach ($keys as $key) {
            if (SurfaceNodes::isGroup($surface, $key) !== false
                || SurfaceNodes::groupOf($surface, $key) !== $canonicalGroup) {
                $errors['keys'][] = trans('menu::messages.error.order_wrong_group', [
                    'key'   => $key,
                    'group' => $groupKey,
                ]);
            }
        }

        return $errors;
    }
}
