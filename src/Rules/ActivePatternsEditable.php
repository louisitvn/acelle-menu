<?php

declare(strict_types=1);

namespace Acelle\Menu\Rules;

use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\NavSurface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The node's "highlights on" patterns may be edited at all.
 *
 * RULED (design §11.2, D5): editable for CUSTOM and PLUGIN items, READ-ONLY for
 * built-in ones, and a section has no patterns whatsoever. Core is the
 * enforcement point — NavTree::set() throws MalformedNavNode on `active` /
 * `active_routes` against a core-sourced node, and throws for any field on a
 * group — so this rule is not the guard. It is the refusal that reaches the
 * admin as a sentence next to the field rather than as a rolled-back
 * contribution that takes every other edit down with it.
 *
 * Applied to the field carrying the patterns; the node it judges is named at
 * construction, because it lives in a different field of the same form.
 */
final class ActivePatternsEditable implements ValidationRule
{
    public function __construct(
        private readonly NavSurface $surface,
        private readonly string $key,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $editable = SurfaceNodes::activeEditable($this->surface, $this->key);

        if ($editable === null) {
            // The node is not declared at all. The `key` field carries its own
            // NavNodeKnown rule and has already said so; repeating it here would
            // print the same complaint twice under two different labels.
            return;
        }

        if ($editable === true) {
            return;
        }

        // Two different refusals, because they have two different fixes: a
        // section can never carry patterns, while a built-in item carries
        // patterns the application itself maintains.
        $isGroup = SurfaceNodes::isGroup($this->surface, $this->key);

        $fail($isGroup === true
            ? trans('menu::messages.error.group_has_no_active')
            : trans('menu::messages.error.core_active_readonly'));
    }
}
