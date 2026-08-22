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
     * These fill the "Other languages" disclosure ONLY. The box an admin sees
     * first is the shared one, which names no language at all and posts under
     * Support\LabelMap::EVERY_LANGUAGE — so this list is no longer the whole of
     * a form's wording section, and no entry in it is special.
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

    // There is deliberately no defaultCode() here any more.
    //
    // It existed to answer one question: which single language a custom menu
    // node MUST carry a label for, since such a node has no built-in wording
    // behind it. The shared label (Support\LabelMap::EVERY_LANGUAGE) answers
    // that question better — it covers every language at once, including ones
    // enabled after the node was created — so the requirement moved to the
    // shared box and the site default stopped being special. Keeping the method
    // would leave a second, weaker idea of "the language that matters" for a
    // future screen to pick up by mistake.
}
