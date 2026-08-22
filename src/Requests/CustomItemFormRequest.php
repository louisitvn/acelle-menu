<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use Acelle\Menu\Dto\CustomItemDraft;
use Acelle\Menu\Nav\Placement;
use Acelle\Menu\Rules\NavGroupExists;
use Acelle\Menu\Rules\NavItemExists;
use Acelle\Menu\Rules\RenderableNavIcon;
use Acelle\Menu\Rules\SafeNavUrl;
use Acelle\Menu\Support\LabelMap;
use Acelle\Menu\Support\LocaleChoice;
use App\Services\Nav\NavSurface;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Everything the create and the edit form of a custom node have in common.
 *
 * The two differ in exactly two places and nowhere else: the create form
 * chooses the identifier and whether the node is a section, and the edit form
 * changes neither. An identifier is what every stored override, every ordering
 * row and every anchor points at, so letting it change would silently orphan
 * all of them; "a section" and "an item" are different SHAPES, not a field.
 */
abstract class CustomItemFormRequest extends AdminRequest
{
    abstract public function surface(): NavSurface;

    abstract public function isGroup(): bool;

    abstract public function slug(): string;

    /**
     * The rules for the `slug` field — real ones on create, none on edit where
     * the field is not submitted at all.
     *
     * @return array<int, mixed>
     */
    abstract protected function slugRules(): array;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isGroup = $this->isGroup();

        $rules = [
            'placement'  => ['required', 'string', Rule::enum(Placement::class)],
            'anchor_key' => $this->anchorRules(),

            // The shared box is what makes the map non-empty; checkLabels()
            // below is where "and it must be the SHARED one" is asked, because
            // `required_array_keys:*` would report the missing key by a name
            // ('*') that appears on no screen.
            'labels'   => ['required', 'array'],
            'labels.*' => LabelMap::boxRules(),

            'enabled' => ['sometimes', 'boolean'],
        ];

        $slugRules = $this->slugRules();

        if ($slugRules !== []) {
            $rules['slug'] = $slugRules;
        }

        if ($isGroup) {
            // A section declares no icon, no address, no target and no highlight
            // patterns — NavShapes gives it none of those fields. They are
            // refused rather than ignored so a form bug cannot post them and be
            // silently dropped.
            return $rules + [
                'icon'         => ['prohibited'],
                'url_kind'     => ['prohibited'],
                'url_value'    => ['prohibited'],
                'target_blank' => ['prohibited'],
                'active'       => ['prohibited'],
            ];
        }

        return $rules + [
            'icon' => ['required', 'string', 'max:64', new RenderableNavIcon()],

            'url_kind'  => ['required', 'string', Rule::in(CustomItemDraft::URL_KINDS)],
            'url_value' => $this->urlValueRules(),

            // The form asks the question as a checkbox ("open in a new tab"),
            // which is the vocabulary an admin has; the two-value `target`
            // column is the storage spelling of the same answer and is mapped in
            // toDraft().
            'target_blank' => ['sometimes', 'boolean'],

            // Required for a link INSIDE this application: such an item that
            // highlights on nothing never shows as the current page anywhere,
            // and a person filling in this form never means that.
            //
            // Optional for a link to ANOTHER WEBSITE, because there the admin
            // has nothing true to type: the browser leaves this application
            // entirely, so no pattern over its paths can ever match. Requiring
            // one made the most obvious custom entry — a link to a help site —
            // impossible to save without inventing a string.
            // CustomItemDraft::NEVER_HIGHLIGHTS is supplied instead, and only
            // when the field was left empty.
            'active'   => $this->activeRules(),
            'active.*' => ['required', 'string', 'max:191', 'regex:/^\S+$/'],
        ];
    }

    /**
     * Only the label boxes need custom wording; every other field on these forms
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

            $this->checkLabels($v);
        });
    }

    public function toDraft(): CustomItemDraft
    {
        $labels    = $this->labels();
        $placement = $this->placement();

        // Reached only after validation passed, so the enum rule has already
        // accepted the value. Naming the impossible case beats a `?? After`
        // that would silently attach the node somewhere nobody chose.
        if ($placement === null) {
            throw new \LogicException('CustomItemFormRequest::toDraft() ran with a placement the enum does not know; the placement rule should have refused the request.');
        }

        if ($this->isGroup()) {
            return CustomItemDraft::group(
                surface: $this->surface(),
                slug: $this->slug(),
                placement: $placement,
                anchorKey: $this->anchorKey(),
                labels: $labels,
                enabled: $this->boolean('enabled'),
            );
        }

        return CustomItemDraft::item(
            surface: $this->surface(),
            slug: $this->slug(),
            placement: $placement,
            anchorKey: $this->anchorKey(),
            labels: $labels,
            icon: (string) $this->input('icon'),
            urlKind: (string) $this->input('url_kind'),
            urlValue: trim((string) $this->input('url_value')),
            // Absent is the ordinary state of an unchecked "open in a new tab"
            // box, and it means the same tab. Named here rather than defaulted
            // in the DTO so the mapping from an HTML checkbox lives with the
            // HTML.
            target: $this->boolean('target_blank') ? CustomItemDraft::TARGET_BLANK : CustomItemDraft::TARGET_SELF,
            activePatterns: $this->activePatterns(),
            enabled: $this->boolean('enabled'),
        );
    }

    /**
     * '' is "no anchor" — the end of the surface — and it is stored as an empty
     * string rather than a null for the same reason nav_faults.anchor_key is:
     * two identical anchors must not differ by how the caller spelled "none".
     */
    public function anchorKey(): string
    {
        $raw = $this->input('anchor_key');

        return is_string($raw) ? trim($raw) : '';
    }

    /**
     * The anchor rule set for this exact (shape, placement) pair.
     *
     * Total over the four placements in each branch, with no default arm: a
     * placement this method does not name would raise UnhandledMatchError
     * rather than fall through to a rule set that happens to be permissive.
     * The enum rule on `placement` runs in the same pass, so an unknown value is
     * reported as such; the guard below keeps this method from being the thing
     * that reports it.
     *
     * @return array<int, mixed>
     */
    private function anchorRules(): array
    {
        $placement = $this->placement();

        if ($placement === null) {
            // Not this method's complaint to make. `placement`'s own enum rule
            // has already failed the request.
            return ['nullable', 'string', 'max:191'];
        }

        $surface = $this->surface();

        if ($this->isGroup()) {
            return match ($placement) {
                // insertGroupAfter / insertGroupBefore anchor on a SECTION.
                Placement::After,
                Placement::Before => ['required', 'string', 'max:191', new NavGroupExists($surface)],

                // appendGroup takes no anchor at all.
                Placement::Append => ['nullable', 'string', 'size:0'],

                // prependGroup() takes no anchor either — "at the very top"
                // names no sibling. Same rule as Append for the same reason.
                Placement::Prepend => ['nullable', 'string', 'size:0'],
            };
        }

        return match ($placement) {
            // insertAfter / insertBefore are insertRelativeToItem(): the anchor
            // is a SIBLING ITEM, and a section key thrown at them raises
            // UnknownNavKey even though the section plainly exists.
            Placement::After,
            Placement::Before => ['required', 'string', 'max:191', new NavItemExists($surface)],

            // appendToGroup / prependToGroup take a SECTION.
            Placement::Append,
            Placement::Prepend => ['required', 'string', 'max:191', new NavGroupExists($surface)],
        };
    }

    /**
     * The submitted placement as the type the applier branches on.
     *
     * null = the form sent something outside the enum. Its own rule reports
     * that; every caller here treats null as "not my complaint" rather than
     * substituting a placement of its own.
     */
    private function placement(): ?Placement
    {
        $raw = $this->input('placement');

        return is_string($raw) ? Placement::tryFrom($raw) : null;
    }

    /**
     * @return array<int, mixed>
     */
    private function activeRules(): array
    {
        // An off-site link highlights on nothing by nature. Anything else —
        // including a `url_kind` the form sent wrongly, which is that field's
        // own complaint to make — keeps the requirement, because for a link
        // inside this application an empty list is a mistake.
        if ($this->input('url_kind') === CustomItemDraft::URL_EXTERNAL) {
            return ['nullable', 'array'];
        }

        return ['required', 'array', 'min:1'];
    }

    /** @return array<int, mixed> */
    private function urlValueRules(): array
    {
        $rules = ['required', 'string', 'max:2000', new SafeNavUrl()];

        $kind = $this->input('url_kind');

        // A kind the form did not send, or sent wrongly, is `url_kind`'s own
        // complaint; this method adds the kind-specific shape only when there
        // is a kind to be specific about.
        if ($kind === CustomItemDraft::URL_INTERNAL) {
            $rules[] = 'starts_with:/';
        }

        if ($kind === CustomItemDraft::URL_EXTERNAL) {
            $rules[] = 'starts_with:http://,https://';
        }

        return $rules;
    }

    private function checkLabels(Validator $v): void
    {
        $labels = $this->labels();
        $codes  = LocaleChoice::activeCodes();

        // Before anything is read out of the map: if a language code were
        // literally '*', the shared box and that language's box would post to
        // one key and one of them would silently win.
        LabelMap::assertReservedKeyIsNotALanguage($codes);

        foreach (array_keys($labels) as $key) {
            // The shared box is not a language and is not checked against the
            // enabled ones: it is the entry that applies whatever they are.
            if ($key === LabelMap::EVERY_LANGUAGE) {
                continue;
            }

            if (!in_array($key, $codes, true)) {
                $v->errors()->add('labels', trans('menu::messages.error.locale_unknown', ['locale' => $key]));
            }
        }

        // A node the admin invents has NO built-in wording behind it, so the
        // shared name is what every language it does not name falls back to.
        // Without it, each of those languages would render this plugin's own
        // "Untitled menu entry" — a real state OverrideApplier::FALLBACK_LABEL_KEY
        // exists to describe honestly, and never one an admin means to create.
        //
        // Asked here rather than with `required_array_keys:*` because that rule
        // reports the missing key by its storage name, and '*' is a string that
        // appears on no screen. This sentence names the box.
        if (LabelMap::shared($labels) === null) {
            $v->errors()->add('labels', trans('menu::messages.error.shared_label_required'));
        }
    }

    /**
     * @return array<string, string> the labels, blanks dropped. Keyed by locale
     *         code plus, when the shared box was filled in, the reserved
     *         LabelMap::EVERY_LANGUAGE key.
     */
    private function labels(): array
    {
        $raw = $this->input('labels');

        if (!is_array($raw)) {
            return [];
        }

        $labels = [];

        foreach ($raw as $key => $label) {
            if (!is_string($key) || !is_string($label)) {
                continue;
            }

            $trimmed = trim($label);

            // A blank box is "I did not name this one", which for a language
            // means it inherits the shared name. It is not a label of zero
            // characters, and the shared box is stripped by the same rule —
            // which is what makes the "shared name is required" check above see
            // a box of spaces as the empty box it is.
            if ($trimmed !== '') {
                $labels[$key] = $trimmed;
            }
        }

        return $labels;
    }

    /** @return list<string> */
    private function activePatterns(): array
    {
        $raw = $this->input('active');

        $patterns = [];

        if (is_array($raw)) {
            foreach ($raw as $pattern) {
                if (is_string($pattern) && trim($pattern) !== '') {
                    $patterns[] = trim($pattern);
                }
            }
        }

        if ($patterns !== []) {
            return $patterns;
        }

        // Empty is only reachable for an OFF-SITE link — activeRules() requires
        // one pattern for every other item — and core refuses an item with none
        // at all. One pattern that cannot match is the truthful stand-in, and it
        // is stated in the DTO rather than invented here.
        return [CustomItemDraft::NEVER_HIGHLIGHTS];
    }
}
