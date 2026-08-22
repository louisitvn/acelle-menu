<?php

declare(strict_types=1);

namespace Acelle\Menu\Support;

use App\Services\Nav\NavShapes;

/**
 * The WRITE side of the platform's `'*'` label convention: what this plugin's
 * two forms post, validate and store.
 *
 * WHAT THE MAP HOLDS. Every key but one is a locale code and means "this entry
 * is called this in that language". The exception is the reserved key '*'
 * (NavShapes::LABEL_ALL_LOCALES), which means THIS LABEL, IN EVERY LANGUAGE.
 *
 *     ['*' => 'Address books']                   → every language says "Address books"
 *     ['*' => 'Address books', 'de' => 'Listen'] → German says "Listen", the rest say
 *                                                  "Address books"
 *     ['de' => 'Listen']                         → German says "Listen", every other
 *                                                  language keeps the built-in wording
 *
 * THE RESOLUTION ORDER IS NOT HERE, AND MUST NOT BE COPIED HERE. It is
 * NavShapes::labelOverride() — locale → '*' — which NavRenderer::label() calls
 * for the customer's sidebar and NavCatalog::preview() calls for the Manager's
 * own rows, both over the node as the whole contributor chain left it. This
 * plugin reads CatalogRow.label_preview verbatim (MenuCatalogReader::managerRow)
 * precisely so the screen that manages the menu cannot disagree with the menu,
 * exactly as it asks core rather than itself about icons, URLs and key shapes.
 *
 * WHY '*' AND NOT "PROMOTE THE DEFAULT LOCALE". Both would let one field rename
 * an entry everywhere. Only '*' keeps "the admin means this word in every
 * language" DISTINGUISHABLE IN STORAGE from "the admin means this word in
 * English", which they can still say through the per-language fields. Promoting
 * `en` implicitly would collapse the two into one stored shape, and no later
 * screen could tell them apart again.
 *
 * WHAT THIS REPLACED. The forms used to render a label box for EVERY installed
 * language at once — nineteen of them on a fully translated install — with no
 * field that meant "all of them". Which language an admin renamed was then an
 * accident of which box they happened to fill: an automated test filled the
 * alphabetically first one (Czech), believed it had renamed the menu, and the
 * English sidebar was of course unchanged. One field that says "every language",
 * with the per-language ones behind an "Other languages" disclosure, is the fix;
 * '*' is what that field stores.
 *
 * SO WHAT THIS CLASS OWNS is only what a FORM needs and a built tree cannot
 * give it: the length limit, the rules and messages every box validates against,
 * the two-source rule for what a box displays after a refused save, and
 * inheritedFrom() — the grey text promising a blank language box the name it
 * will actually inherit.
 */
final class LabelMap
{
    /**
     * The reserved key: "this label, in every language".
     *
     * AN ALIAS, NOT A SECOND DEFINITION. The literal belongs to the platform —
     * NavShapes::LABEL_ALL_LOCALES — because the platform is what RESOLVES it,
     * in NavShapes::labelOverride(). Spelling '*' again here would be a copy of
     * a contract in the class that writes it, free to drift from the class that
     * reads it; this plugin's own rule for icons, URLs and key shapes is the
     * same one, and for the same reason.
     *
     * The local name exists so the forms and the requests read in the plugin's
     * own vocabulary. Not a locale, and never offered as one:
     * LocaleChoice::activeLocales() lists languages, and this is the entry that
     * applies regardless of them.
     */
    public const EVERY_LANGUAGE = NavShapes::LABEL_ALL_LOCALES;

    /**
     * How long one label may be, matching `acelle_menu_overrides.label_override`
     * and `acelle_menu_custom_items.label` as the migrations size them.
     *
     * Declared once because the rule list and the message that explains the rule
     * must never disagree about the number — a refusal quoting a limit the rule
     * does not enforce sends the admin trimming to the wrong length.
     */
    public const MAX_LENGTH = 191;

    /**
     * The label that applies in every language, or null when the admin only ever
     * named specific ones.
     *
     * @param array<string, mixed>|null $labels the STORED map. Values are typed
     *        mixed because `label_override` is an Eloquent `array` cast over a
     *        JSON column: a row hand-edited in the database can hold anything,
     *        and this must not be the code that turns that into a TypeError.
     */
    public static function shared(?array $labels): ?string
    {
        if ($labels === null) {
            return null;   // never renamed — the state of nearly every node
        }

        // null = the map carries no shared entry, which is what an override
        // written only through the per-language fields looks like.
        $value = $labels[self::EVERY_LANGUAGE] ?? null;

        // is_string, not a cast. A non-string here is a corrupt row, which
        // OverrideApplier refuses at render with a durable fault and
        // MenuCatalogReader lists as AttentionKind::CorruptOverride with a
        // Delete. Answering null lets the admin reach that panel; casting would
        // print `Array` on the page that repairs it.
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * What a language the admin did NOT name falls back to.
     *
     * This is the string a blank per-language box shows as its PLACEHOLDER, so
     * an admin can tell "this language inherits the shared name" from "this
     * language happens to be spelled the same way" — an empty box showing
     * "Address books" in grey is the first, a filled box reading "Address books"
     * is the second.
     *
     * Takes the two authorities directly rather than the stored map, because the
     * form must answer this about the shared box AS IT NOW READS: after a
     * refused save the admin is looking at a shared name they typed and have not
     * managed to store yet, and a placeholder quoting the stored one would
     * promise the wrong inheritance.
     *
     * @param string|null $shared   the shared name, null when there is none
     * @param string|null $declared the built-in wording, null for a section that
     *                              declares no label_key at all
     */
    public static function inheritedFrom(?string $shared, ?string $declared): ?string
    {
        // A shared label is a statement of intent — "call it this everywhere" —
        // so it outranks the built-in wording. That is the whole point of '*'
        // and it is why this is not a habitual `??` chain: the two operands are
        // two different authorities, in a decided order.
        if ($shared !== null && $shared !== '') {
            return $shared;
        }

        return $declared;
    }

    /**
     * What one label box on the form shows.
     *
     * TWO SOURCES, in a fixed order. A refused save wins, INCLUDING a box the
     * admin deliberately emptied — refilling that from the stored row would
     * silently undo the clearing they just asked for. With no refused save
     * behind it ($submitted null), the stored value shows.
     *
     * Both arguments are mixed because both can be malformed: old input is
     * whatever the browser posted, and a stored value is whatever the JSON
     * column holds. Neither is coerced; a non-string is shown as an empty box,
     * and the attention panel is what tells the admin the row is corrupt.
     */
    public static function box(mixed $submitted, mixed $stored): string
    {
        if ($submitted !== null) {
            return is_string($submitted) ? $submitted : '';
        }

        return is_string($stored) ? $stored : '';
    }

    /**
     * The rules every label box obeys, on both forms.
     *
     * A blank box is "nothing to say here", never a label of zero characters:
     * on the node form it means "keep the built-in wording", on the custom form
     * it means "inherit the shared name". Both requests strip blanks in the same
     * place, so `nullable` here is what lets them.
     *
     * @return array<int, mixed>
     */
    public static function boxRules(): array
    {
        return ['nullable', 'string', 'max:' . self::MAX_LENGTH];
    }

    /**
     * What a refused label box says, instead of what Laravel would say.
     *
     * Left to itself Laravel prints "The labels.* field must not be greater than
     * 191 characters." — a field name that appears on no screen, and one whose
     * '*' reads as the wildcard rather than as the shared box. These sentences
     * name the thing the admin is looking at and never interpolate :attribute.
     *
     * Wildcard message keys, which Validator matches with Str::is, so ONE entry
     * covers the shared box and every language box alike.
     *
     * @return array<string, string>
     */
    public static function boxMessages(): array
    {
        return [
            'labels.*.string' => (string) trans('menu::messages.error.label_not_text'),
            'labels.*.max'    => (string) trans('menu::messages.error.label_too_long', [
                'max' => self::MAX_LENGTH,
            ]),
        ];
    }

    /**
     * '*' must mean "every language" and nothing else.
     *
     * If an installation ever enabled a language whose code is literally '*',
     * the shared box and that language's box would post to the same key and one
     * of them would silently win — the admin's German applied everywhere, or
     * their "everywhere" applied to German alone. There is no sensible way to
     * pick, so this refuses instead of picking.
     *
     * NavShapes::LABEL_ALL_LOCALES argues the state is unreachable, because a
     * `Language::code` is the name of a directory under resources/lang and '*'
     * is not a legal one. That argument is the PLATFORM'S, about a column this
     * plugin does not own, and the cost of asking anyway is one in_array over a
     * list already in hand. It is asked at the two places that turn form input
     * into a key — nowhere on the render path.
     *
     * @param list<string> $codes the enabled language codes
     */
    public static function assertReservedKeyIsNotALanguage(array $codes): void
    {
        if (in_array(self::EVERY_LANGUAGE, $codes, true)) {
            throw new \RuntimeException(
                "This installation has a language whose code is '" . self::EVERY_LANGUAGE . "', which "
                . 'the Menu Manager reserves to mean "this label, in every language". A menu label '
                . 'saved now would apply to that one language or to all of them with no way to tell '
                . 'which. Rename or disable that language under Languages.',
            );
        }
    }
}
