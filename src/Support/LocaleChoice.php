<?php

declare(strict_types=1);

namespace Acelle\Menu\Support;

use App\Model\Language;

/**
 * Which language the Manager UI shows labels in.
 *
 * The Manager edits per-locale labels, so every page it renders is a page ABOUT
 * one language. The language is a real, named choice — never inferred, never
 * quietly corrected to the admin's own when the requested one is unknown.
 */
final class LocaleChoice
{
    /**
     * The requested locale, or the admin's own when none was requested.
     *
     * null means the caller asked for a language this installation does not
     * have enabled. It is a REFUSAL, not a fallback: silently answering in
     * English would have the admin type a Spanish label into a field the
     * heading says is Spanish and save it under `en`.
     */
    public static function resolve(?string $requested): ?string
    {
        if ($requested === null || $requested === '') {
            // The locale the `backend` middleware already set from the admin's
            // own language row. Nothing is guessed here.
            return app()->getLocale();
        }

        return in_array($requested, self::activeCodes(), true) ? $requested : null;
    }

    /** @return list<string> */
    public static function activeCodes(): array
    {
        /** @var list<string> $codes */
        $codes = Language::active()->orderBy('name')->pluck('code')->all();

        return $codes;
    }

    /**
     * The enabled languages as the forms label them — code AND human name.
     *
     * A per-locale label field headed `de` is a field an admin has to decode;
     * headed "German" it is one they can fill in. The code travels alongside
     * because it is what the field POSTS under and what the row stores.
     *
     * @return list<array{code: string, name: string}>
     */
    public static function activeLocales(): array
    {
        $rows = [];

        foreach (Language::active()->orderBy('name')->get() as $language) {
            $rows[] = [
                'code' => (string) $language->code,
                'name' => (string) $language->name,
            ];
        }

        return $rows;
    }

    /**
     * The locale a custom item MUST carry a label for: without it the item has
     * no wording at all in the language most of this installation reads.
     */
    public static function defaultCode(): string
    {
        $default = Language::getFirstDefaultLanguage();

        // No default language row is a broken installation, not a state with a
        // sensible stand-in: every page of the application resolves its wording
        // through it. Failing here names the cause; falling back to 'en' would
        // let the admin save labels the rest of the app never reads.
        if ($default === null) {
            throw new \RuntimeException(
                'No default language is configured, so the Menu Manager cannot decide which label '
                . 'a custom menu item is required to carry. Set a default language under Languages.',
            );
        }

        return (string) $default->code;
    }
}
