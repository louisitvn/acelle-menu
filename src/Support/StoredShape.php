<?php

declare(strict_types=1);

namespace Acelle\Menu\Support;

/**
 * What a stored JSON column promises, checked.
 *
 * `label_override` promises locale => non-empty text and `active_override`
 * promises a list of non-empty patterns. Eloquent's `array` cast hands back
 * whatever is in the column, so a row hand-edited in the database or written by
 * an older release can hold a nested map, a list of numbers, or an empty array —
 * none of which core will accept, and one of which (a nested map) crashed the
 * Manager page with a TypeError while the customer sidebar carried on refusing
 * the row correctly.
 *
 * Every method answers NULL for "not the shape the column promises", and every
 * caller must REFUSE the row on null. None of them substitutes a plausible
 * value: OverrideApplier refuses the row at render with a durable fault, and
 * MenuCatalogReader lists it as AttentionKind::CorruptOverride with a Delete.
 * The two ask the same question here so they cannot drift into disagreeing
 * about which rows are storable.
 */
final class StoredShape
{
    /**
     * @return array<string, string>|null locale => label
     */
    public static function labelMap(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }

        $map = [];

        foreach ($raw as $locale => $label) {
            if (!is_string($locale) || $locale === '' || !is_string($label) || $label === '') {
                return null;
            }

            $map[$locale] = $label;
        }

        return $map;
    }

    /**
     * @return list<string>|null
     */
    public static function stringList(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }

        $list = [];

        foreach ($raw as $value) {
            if (!is_string($value) || $value === '') {
                return null;
            }

            $list[] = $value;
        }

        return $list;
    }
}
