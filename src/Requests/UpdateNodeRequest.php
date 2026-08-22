<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use Acelle\Menu\Dto\OverrideEdit;
use Acelle\Menu\Rules\ActivePatternsEditable;
use Acelle\Menu\Rules\NavGroupExists;
use Acelle\Menu\Rules\NavNodeKnown;
use Acelle\Menu\Rules\RenderableNavIcon;
use Acelle\Menu\Support\LabelMap;
use Acelle\Menu\Support\LocaleChoice;
use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\NavSurface;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The edit form for a node the menu already lists.
 *
 * The node's key is validated with NavNodeKnown against the ONE built tree.
 * That used to be a union of two trees — a hidden node was absent from the built
 * one because hide() deleted it, and a custom entry of this plugin's was absent
 * from the suspended-applier baseline — and asking either alone broke a real
 * flow. W1.1's tombstone collapsed both back into one question.
 *
 * `visibility` is a three-valued select, not a checkbox, because the answer has
 * three values: leave it to whoever declared the node, hide it, or insist it is
 * shown even though a contributor hides it. A checkbox could only carry two, and
 * deriving the third from the current tree would silently DROP a stored
 * "always shown" the moment the plugin that hid the node was disabled — the
 * un-hide would look like "no opinion" and the next save would erase it.
 *
 * `labels` arrives from a form with ONE box on show — the shared name, which
 * posts under Support\LabelMap::EVERY_LANGUAGE ('*') — plus one box per
 * installed language behind a disclosure. Every box posts on every save,
 * disclosure open or shut, so this request sees the whole map either way and
 * "the admin cleared the German box" is expressible rather than being confused
 * with "the German box was not rendered".
 */
final class UpdateNodeRequest extends AdminRequest
{
    /**
     * The three visibility instructions, as the form spells them. The blade
     * renders exactly these, in this order.
     *
     * @var list<string>
     */
    public const VISIBILITY = ['inherit', 'hidden', 'shown'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $surface = $this->surfaceFromRoute();
        $key     = (string) $this->input('key', '');

        return [
            'key' => ['required', 'string', 'max:191', new NavNodeKnown($surface)],

            // Total set, enumerated here so an unknown value is a validation
            // error the admin sees and never a silent fall-through to "inherit"
            // in toDto()'s match.
            'visibility' => ['sometimes', 'string', Rule::in(self::VISIBILITY)],

            // A blank field is not a missing field: it is "stop renaming this
            // node here", which is why the element rule is nullable rather than
            // required_with. toDto() strips the blanks; a form where every box
            // is blank becomes a null override, never [].
            //
            // The `.*` here is Laravel's EVERY-ELEMENT wildcard and has nothing
            // to do with LabelMap::EVERY_LANGUAGE, which is a literal key inside
            // the array. The two spellings coincide and mean different things;
            // the element rule covers the shared box exactly as it covers every
            // language box, which is what we want either way.
            'labels'   => ['sometimes', 'array'],
            'labels.*' => LabelMap::boxRules(),

            'moved_to_group' => ['nullable', 'string', 'max:191', new NavGroupExists($surface)],

            'icon' => ['nullable', 'string', 'max:64', new RenderableNavIcon()],

            // min:1, and this REFUSES A CONFIGURATION CORE WOULD ACCEPT.
            // NavTree::assertWellFormed rejects an item whose `active` and
            // `active_routes` are BOTH empty; this plugin never writes
            // `active_routes`, and neither CatalogRow nor NavTree::flatten()
            // reports the node's declared `active_routes`, so there is no way
            // from here to tell whether an empty list is legal for this
            // particular node. An item that highlights only by route name is
            // therefore not editable down to zero patterns. Refusing is the only
            // honest choice: accepting would roll back the whole Menu Manager
            // contribution on the next render, taking every other edit with it.
            'active'   => ['nullable', 'array', 'min:1', new ActivePatternsEditable($surface, $key)],
            'active.*' => ['string', 'max:191', 'regex:/^\S+$/'],
        ];
    }

    /**
     * Only the label boxes need custom wording; every other field on this form
     * is named on screen exactly as Laravel names it.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return LabelMap::boxMessages();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $surface = $this->surfaceFromRoute();
            $key     = (string) $this->input('key');

            // Hoisted out of the loop: one query, not one per language filled in.
            $codes = LocaleChoice::activeCodes();

            // Before anything is read out of the map: if a language code were
            // literally '*', the shared box and that language's box would post
            // to one key and one of them would silently win. Refuse rather than
            // pick — see LabelMap::assertReservedKeyIsNotALanguage().
            LabelMap::assertReservedKeyIsNotALanguage($codes);

            foreach (array_keys($this->labelInput()) as $locale) {
                // The shared box is not a language and is not checked against
                // the enabled ones: it is the entry that applies whatever they
                // are.
                if ($locale === LabelMap::EVERY_LANGUAGE) {
                    continue;
                }

                if (!in_array($locale, $codes, true)) {
                    $v->errors()->add('labels', trans('menu::messages.error.locale_unknown', [
                        'locale' => $locale,
                    ]));
                }
            }

            // Asked of the one built tree, which holds tombstoned nodes and
            // this plugin's own custom entries alike.
            if ($this->isGroup($surface, $key) && $this->input('moved_to_group') !== null) {
                $v->errors()->add('moved_to_group', trans('menu::messages.error.group_cannot_move'));
            }
        });
    }

    public function toDto(): OverrideEdit
    {
        $surface = $this->surfaceFromRoute();
        $key     = (string) $this->input('key');

        return new OverrideEdit(
            surface: $surface,
            key: $key,
            isGroup: $this->isGroup($surface, $key),
            hidden: $this->visibility(),
            labels: $this->labels(),
            movedToGroup: $this->nullableString('moved_to_group'),
            icon: $this->nullableString('icon'),
            active: $this->active(),
        );
    }

    /**
     * The submitted visibility instruction, as the tri-state the applier stores.
     *
     * A form that omits the field entirely states no opinion — which is what a
     * "Save order" submission does, and what every untouched node stores.
     */
    private function visibility(): ?bool
    {
        $raw = $this->input('visibility');

        if (!is_string($raw)) {
            return null;
        }

        // No default arm. Rule::in has already refused anything outside the set,
        // so an unmatched value here is a contract break between the rule list
        // and this method, and UnhandledMatchError says so at the seam rather
        // than quietly storing "no opinion".
        return match ($raw) {
            'inherit' => null,
            'hidden'  => true,
            'shown'   => false,
        };
    }

    /**
     * The rename, with blanks dropped.
     *
     * Keyed by locale code plus, when the shared box was filled in, the reserved
     * LabelMap::EVERY_LANGUAGE key. Both are treated identically here — a blank
     * box is dropped whichever box it is, which is what makes "clear the shared
     * name but keep my German one" and "clear my German one but keep the shared
     * name" both expressible in one save.
     *
     * @return array<string, string>|null null = every box was blank, so this
     *         node is renamed nowhere
     */
    private function labels(): ?array
    {
        $labels = [];

        foreach ($this->labelInput() as $locale => $label) {
            $trimmed = trim($label);

            if ($trimmed !== '') {
                $labels[$locale] = $trimmed;
            }
        }

        // Deliberately null and not []: see OverrideEdit::$labels.
        return $labels === [] ? null : $labels;
    }

    /** @return array<string, string> */
    private function labelInput(): array
    {
        $raw = $this->input('labels');

        if (!is_array($raw)) {
            return [];
        }

        $labels = [];

        foreach ($raw as $locale => $label) {
            // A non-string value is a malformed submission, not a label. It is
            // dropped here and reported by the `labels.*` string rule, which has
            // already run — this loop only ever shapes input the rules accepted.
            if (is_string($locale) && is_string($label)) {
                $labels[$locale] = $label;
            }
        }

        return $labels;
    }

    /**
     * @return list<string>|null null = the declared patterns stand; [] = the
     *         admin chose "highlight on nothing", which is a different thing.
     */
    private function active(): ?array
    {
        if (!$this->has('active')) {
            return null;
        }

        $raw = $this->input('active');

        if (!is_array($raw)) {
            return null;
        }

        return array_values(array_map(static fn (mixed $p): string => (string) $p, $raw));
    }

    private function nullableString(string $field): ?string
    {
        $value = $this->input($field);

        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    private function isGroup(NavSurface $surface, string $key): bool
    {
        // null = the surface does not declare the key at all. NavNodeKnown has
        // already failed the request in that case, so this is reached only for a
        // key the tree declares; `?? false` here would be the habitual
        // null-coalesce this project forbids, so the three states are named.
        $isGroup = SurfaceNodes::isGroup($surface, $key);

        if ($isGroup === null) {
            throw new \LogicException(
                "UpdateNodeRequest::toDto() reached a key this menu does not declare ('{$key}'). "
                . 'NavNodeKnown should have refused the request first.',
            );
        }

        return $isGroup;
    }
}
