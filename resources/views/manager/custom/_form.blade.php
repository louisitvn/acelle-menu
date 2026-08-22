{{--
    Menu Manager — create or edit a node the ADMIN owns.

    Rendered as the side-panel body (AJAX fragment) and inside
    manager/custom/create.blade.php / edit.blade.php (the no-JS path). Extends
    nothing, contains no <script>; McMenuManager.mountForm() wires it.

    INPUT:
      $surface       \App\Services\Nav\NavSurface
      $item          ?\Acelle\Menu\Models\MenuCustomItem   null = create
      $isGroup       bool     the kind being created or edited
      $locale        string   the language the tree was being read in; posted
                     back so a save returns there
      $locales       list<array{code:string,name:string}>
      $anchors       list<array{key:string,label:string,is_group:bool}>
                     EVERY live node on this surface, groups included. Filtered
                     client-side by placement; the server validates it again
                     with NavNodeExists / NavGroupExists, which is what makes
                     the no-JS path safe rather than merely permissive.
      $formAction    string   route to POST to

    WHAT AN ADMIN-CREATED ITEM IS, exactly:
      A menu entry that always renders. It carries no visibility condition, and
      this form offers none — increment 1 has no admin-set gate, so the gate
      sentence such an item shows is "Always visible." and that is the truth,
      not a placeholder. Access to whatever it links to is still the route
      policy's business.
--}}

@php
    /** Editing an existing row, or creating a new one. Drives labels and the delete zone. */
    $isEdit = $item !== null;

    /**
     * The stored labels. On create there are none; the cast gives an array, so
     * an empty one is the honest starting state rather than a null.
     *
     * Keyed by locale code plus the reserved LabelMap::EVERY_LANGUAGE ('*'),
     * which means "this label, in every language" — see the Wording section.
     */
    $labels = $isEdit ? $item->label : [];

    /** The key the shared box posts under, and the length every box allows. */
    $sharedKey = \Acelle\Menu\Support\LabelMap::EVERY_LANGUAGE;
    $maxLabel  = \Acelle\Menu\Support\LabelMap::MAX_LENGTH;

    /**
     * Every box's value. old() first — a refused save wins, INCLUDING a box the
     * admin deliberately emptied — then what is stored.
     *
     * old('labels.*') reads the LITERAL key '*': Arr::get walks dotted segments
     * and does not expand wildcards. Only the validation rule list spells
     * `labels.*` as "every element".
     */
    $sharedBox = \Acelle\Menu\Support\LabelMap::box(
        old('labels.' . $sharedKey),
        $labels[$sharedKey] ?? null,
    );

    $languageBoxes = [];

    foreach ($locales as $language) {
        $languageBoxes[$language['code']] = \Acelle\Menu\Support\LabelMap::box(
            old('labels.' . $language['code']),
            // Absent = this language was never named, the normal state.
            $labels[$language['code']] ?? null,
        );
    }

    /**
     * OPEN on load when the admin already has a per-language wording of their
     * own — returning to an entry you customised and not seeing the
     * customisation is how it gets silently overwritten — and open when a label
     * was refused, because a refusal folded out of sight cannot be acted on.
     */
    $languagesOpen = array_filter($languageBoxes, static fn (string $v): bool => $v !== '') !== []
        || $errors->has('labels')
        || $errors->has('labels.*');

    /*
     * On CREATE the anchor may be pre-chosen by the caller: the tree's per-section
     * "Add entry" button links here with the section it was clicked in, so the
     * admin lands on a form already pointed at the place they were looking at
     * instead of re-picking it from a list of thirty.
     *
     * It is a PREFILL, not a lock — the select is still there and still free.
     * An anchor the surface does not know is simply not among the options, so a
     * hand-edited query string cannot smuggle one in; the anchor rules on the
     * request are what actually enforce it, and they run either way.
     */
    $placement      = old('placement', $isEdit ? $item->placement : 'append');
    $anchorKey      = old(
        'anchor_key',
        $isEdit ? $item->anchor_key : (string) request()->query('anchor_key', ''),
    );
    $urlKind        = old('url_kind', $isEdit ? $item->url_kind : 'internal');
    // active_patterns is NULL by schema for a section, which declares no
    // highlight rule at all — a real domain null, not an unfilled column. The
    // list is only ever read inside the item-only block below.
    $activePatterns = old('active', $isEdit ? ($item->active_patterns ?? []) : []);
@endphp

<div data-menu-form data-menu-custom-form data-menu-is-group="{{ $isGroup ? '1' : '0' }}">

    @include('menu::manager._errors')

    <form method="POST" action="{{ $formAction }}">
        @csrf
        {{-- The language this page is being read in, carried back so the save
             returns to it rather than to the admin's own. --}}
        <input type="hidden" name="locale" value="{{ $locale }}">
        <input type="hidden" name="surface" value="{{ $surface->value }}">
        <input type="hidden" name="is_group" value="{{ $isGroup ? '1' : '0' }}">

        {{-- ── Identity ─────────────────────────────────────────────────── --}}
        <div class="mc-side-panel-section">
            <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_identity') }}</div>

            @if ($isEdit)
                {{-- The key is the contract (invariant I2): it is what every
                     stored override, every anchor and every upgrade path points
                     at. It is shown, and it does not change. --}}
                <div class="mc-form-group">
                    <label class="mc-form-label">{{ trans('menu::messages.form.slug') }}</label>
                    <div class="mn-form-readonly">{{ $item->key }}</div>
                    <p class="mc-form-help">{{ trans('menu::messages.form.slug_immutable') }}</p>
                </div>
            @else
                <div class="mc-form-group">
                    <label class="mc-form-label mc-form-required" for="mn-slug">{{ trans('menu::messages.form.slug') }}</label>
                    <input type="text"
                           class="mc-form-input"
                           id="mn-slug"
                           name="slug"
                           required
                           maxlength="48"
                           pattern="[a-z][a-z0-9_]{1,47}"
                           value="{{ old('slug') }}">
                    <p class="mc-form-help">{{ trans('menu::messages.form.slug_help') }}</p>
                </div>
            @endif
        </div>

        {{-- ── Wording ──────────────────────────────────────────────────────
             ONE box on show, and it means EVERY language. Same change, and the
             same reason, as the node form: a box per installed language with
             nothing meaning "all of them" made the language an admin had named
             an accident of which box they happened to fill.

             REQUIRED here, unlike on the node form. A node the admin invents has
             no built-in wording behind it: with no shared name, every language
             they did not open the disclosure for would render the plugin's own
             "Untitled menu entry" fallback.
        --}}
        <div class="mc-side-panel-section">
            <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_wording') }}</div>

            <div class="mc-form-group">
                <label class="mc-form-label mc-form-required" for="mn-clabel-shared">
                    {{ trans('menu::messages.form.label_shared') }}
                </label>

                <input type="text"
                       class="mc-form-input"
                       id="mn-clabel-shared"
                       name="labels[{{ $sharedKey }}]"
                       data-menu-shared-label
                       required
                       maxlength="{{ $maxLabel }}"
                       value="{{ $sharedBox }}">

                <p class="mc-form-help">{{ trans('menu::messages.form.custom_label_shared_help') }}</p>
            </div>

            {{-- A NATIVE <details> — the platform's mc-explainer is one
                 (components.css C23). Not mc-collapsible-card: that folds with
                 JavaScript and cannot be opened without it, and these are real
                 inputs the no-JS page must reach. `open` is server-rendered, so
                 the panel never paints shut over a value or an error. --}}
            <details class="mc-explainer mc-explainer-sm mn-form-languages" {{ $languagesOpen ? 'open' : '' }}>
                <summary>{{ trans('menu::messages.form.other_languages') }}</summary>

                <div class="mc-explainer-body">
                    <p>{{ trans('menu::messages.form.other_languages_custom_help') }}</p>

                    <div class="mn-form-locales">
                        @foreach ($locales as $language)
                            <div class="mc-form-group">
                                <label class="mc-form-label" for="mn-clabel-{{ $language['code'] }}">
                                    {{ $language['name'] }}
                                </label>

                                <input type="text"
                                       class="mc-form-input"
                                       id="mn-clabel-{{ $language['code'] }}"
                                       name="labels[{{ $language['code'] }}]"
                                       data-menu-language-label
                                       maxlength="{{ $maxLabel }}"
                                       value="{{ $languageBoxes[$language['code']] }}"
                                       {{-- The word this language ACTUALLY gets
                                            if the box stays empty: the shared
                                            name as it now reads. Empty only
                                            while the required box above is. --}}
                                       placeholder="{{ $sharedBox }}">
                            </div>
                        @endforeach
                    </div>
                </div>
            </details>
        </div>

        {{-- ── Placement ────────────────────────────────────────────────── --}}
        <div class="mc-side-panel-section">
            <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_placement') }}</div>

            <div class="mc-form-group">
                <label class="mc-form-label mc-form-required" for="mn-placement">{{ trans('menu::messages.form.placement') }}</label>

                <select class="mc-form-select" id="mn-placement" name="placement" required data-menu-placement>
                    <option value="after"   {{ $placement === 'after'   ? 'selected' : '' }}>{{ trans('menu::messages.form.placement_after') }}</option>
                    <option value="before"  {{ $placement === 'before'  ? 'selected' : '' }}>{{ trans('menu::messages.form.placement_before') }}</option>
                    <option value="append"  {{ $placement === 'append'  ? 'selected' : '' }}>{{ trans('menu::messages.form.placement_append') }}</option>

                    {{-- "At the start of" — LIVE for sections as well as items
                         since the platform grew prependGroup(). It was rendered
                         and DISABLED here, with the reason attached rather than
                         quietly omitted, for as long as the platform shipped
                         prependToGroup() for items and nothing for sections. --}}
                    <option value="prepend" {{ $placement === 'prepend' ? 'selected' : '' }}>
                        {{ trans('menu::messages.form.placement_prepend') }}
                    </option>
                </select>
            </div>

            <div class="mc-form-group" data-menu-anchor-group>
                <label class="mc-form-label" for="mn-anchor">{{ trans('menu::messages.form.anchor') }}</label>

                <select class="mc-form-select" id="mn-anchor" name="anchor_key" data-menu-anchor>
                    {{-- The empty anchor is "the end of the menu itself", which
                         is only meaningful for a section placed with "at the
                         end of". Spelled '' rather than left unselected so the
                         two cannot be confused. --}}
                    <option value="" {{ $anchorKey === '' ? 'selected' : '' }}>
                        {{ trans('menu::messages.form.anchor_surface_end') }}
                    </option>

                    @foreach ($anchors as $anchor)
                        <option value="{{ $anchor['key'] }}"
                                data-menu-anchor-is-group="{{ $anchor['is_group'] ? '1' : '0' }}"
                                {{ $anchorKey === $anchor['key'] ? 'selected' : '' }}>
                            {{ $anchor['is_group'] ? '▸ ' : '   ' }}{{ $anchor['label'] }} — {{ $anchor['key'] }}
                        </option>
                    @endforeach
                </select>

                <p class="mc-form-help">{{ trans('menu::messages.form.anchor_help') }}</p>
            </div>
        </div>

        {{-- ── Everything below belongs to an ITEM. A section declares no icon,
             no link and no highlight rule, so for a section these blocks are
             not rendered at all — not rendered-and-ignored, and not
             rendered-and-disabled, either of which would leave a keyboard user
             tabbing through fields that mean nothing. ────────────────────── --}}
        @unless ($isGroup)
            <div class="mc-side-panel-section">
                <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_appearance') }}</div>

                <div class="mc-form-group">
                    <label class="mc-form-label mc-form-required" for="mn-cicon">{{ trans('menu::messages.form.icon') }}</label>

                    <input type="text"
                           class="mc-form-input"
                           id="mn-cicon"
                           name="icon"
                           list="mn-icon-names-custom"
                           required
                           maxlength="64"
                           value="{{ old('icon', $isEdit ? $item->icon : '') }}">

                    <datalist id="mn-icon-names-custom">
                        @foreach (\App\Services\Nav\NavIcons::MC_ICON_NAMES as $name)
                            <option value="{{ $name }}"></option>
                        @endforeach
                    </datalist>

                    <p class="mc-form-help">{{ trans('menu::messages.form.icon_help') }}</p>
                </div>
            </div>

            <div class="mc-side-panel-section">
                <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_link') }}</div>

                <div class="mc-form-group">
                    <label class="mc-form-label">{{ trans('menu::messages.form.url_kind') }}</label>

                    <div class="mc-radio-cards" data-menu-url-kind>
                        <label class="mc-radio-card {{ $urlKind === 'internal' ? 'active' : '' }}">
                            <input type="radio"
                                   class="mc-radio-card-input"
                                   name="url_kind"
                                   value="internal"
                                   {{ $urlKind === 'internal' ? 'checked' : '' }}>
                            <div class="mc-radio-card-content">
                                <div class="mc-radio-card-title">{{ trans('menu::messages.form.url_internal') }}</div>
                                <div class="mc-radio-card-desc">{{ trans('menu::messages.form.url_internal_desc') }}</div>
                            </div>
                        </label>

                        <label class="mc-radio-card {{ $urlKind === 'external' ? 'active' : '' }}">
                            <input type="radio"
                                   class="mc-radio-card-input"
                                   name="url_kind"
                                   value="external"
                                   {{ $urlKind === 'external' ? 'checked' : '' }}>
                            <div class="mc-radio-card-content">
                                <div class="mc-radio-card-title">{{ trans('menu::messages.form.url_external') }}</div>
                                <div class="mc-radio-card-desc">{{ trans('menu::messages.form.url_external_desc') }}</div>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="mc-form-group">
                    <label class="mc-form-label mc-form-required" for="mn-url">{{ trans('menu::messages.form.url_value') }}</label>
                    <input type="text"
                           class="mc-form-input mc-mono-field"
                           id="mn-url"
                           name="url_value"
                           required
                           maxlength="2000"
                           value="{{ old('url_value', $isEdit ? $item->url_value : '') }}">
                    {{-- Both wordings ride on the element so the script never
                         holds copy of its own. --}}
                    <p class="mc-form-help"
                       data-menu-url-help
                       data-menu-url-help-internal="{{ trans('menu::messages.form.url_value_help_internal') }}"
                       data-menu-url-help-external="{{ trans('menu::messages.form.url_value_help_external') }}">
                        {{ $urlKind === 'external'
                            ? trans('menu::messages.form.url_value_help_external')
                            : trans('menu::messages.form.url_value_help_internal') }}
                    </p>
                </div>

                {{-- The field POSTS as `target_blank`, which is the name
                     CustomItemFormRequest validates and reads; the two-value
                     `target` column is the STORAGE spelling and the request maps
                     to it in toDraft(). They were spelled differently once: the
                     form posted `target`, nothing validated it, the request read
                     an absent `target_blank`, and every entry saved as
                     "same tab" under a green "Saved." banner. The hidden
                     companion carries the unchecked state, because a bare
                     checkbox submits nothing when off. --}}
                <input type="hidden" name="target_blank" value="0">

                <label class="mc-switch">
                    <input type="checkbox"
                           class="mc-switch-input"
                           name="target_blank"
                           value="1"
                           {{ old('target_blank', $isEdit && $item->target === 'blank' ? '1' : '0') === '1' ? 'checked' : '' }}>
                    <span class="mc-switch-slider"></span>
                    {{ trans('menu::messages.form.target_blank') }}
                </label>
            </div>

            <div class="mc-side-panel-section">
                <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_highlighting') }}</div>

                <div class="mc-form-group">
                    {{-- Required for a link inside this application, optional
                         for one to another website: a browser that leaves this
                         application is never on one of its paths, so there is no
                         true pattern to type. The server decides the same way
                         (CustomItemFormRequest::activeRules), so switching the
                         link type after this page rendered cannot save a state
                         the server refuses. --}}
                    <label class="mc-form-label {{ $urlKind === 'external' ? '' : 'mc-form-required' }}"
                           for="mn-cactive-field">{{ trans('menu::messages.form.active_patterns') }}</label>

                    <div class="mc-tag-input"
                         data-mc-tag-input
                         data-name="active[]"
                         data-value="{{ implode(',', $activePatterns) }}">
                        <div class="mc-tag-input-chips" data-mc-tag-chips></div>
                        <input type="text"
                               class="mc-tag-input-field"
                               id="mn-cactive-field"
                               data-mc-tag-field
                               placeholder="{{ trans('menu::messages.form.active_patterns_placeholder') }}">
                    </div>

                    <p class="mc-form-help">{{ trans('menu::messages.form.active_patterns_help') }}</p>
                    <p class="mc-form-help">{{ trans('menu::messages.form.active_patterns_external_help') }}</p>
                </div>
            </div>
        @endunless

        {{-- ── Enabled ──────────────────────────────────────────────────── --}}
        <div class="mc-side-panel-section">
            <input type="hidden" name="enabled" value="0">

            <label class="mc-switch">
                <input type="checkbox"
                       class="mc-switch-input"
                       name="enabled"
                       value="1"
                       {{ old('enabled', $isEdit ? ($item->enabled ? '1' : '0') : '1') === '1' ? 'checked' : '' }}>
                <span class="mc-switch-slider"></span>
                {{ trans('menu::messages.form.enabled') }}
            </label>

            <p class="mc-form-help">{{ trans('menu::messages.form.enabled_help') }}</p>
        </div>

        <div class="mn-form-actions">
            <button type="submit" class="mc-btn mc-btn-primary">
                {{ $isEdit ? trans('menu::messages.action.save') : trans('menu::messages.action.create') }}
            </button>

            <a href="{{ route('plugin.acelle.menu.surface', ['surface' => $surface->value]) }}"
               class="mc-btn mc-btn-ghost"
               data-menu-cancel>
                {{ trans('menu::messages.action.cancel') }}
            </a>
        </div>
    </form>

    @if ($isEdit)
        <div class="mn-form-danger-zone">
            <div>
                <div class="mc-form-label">{{ trans('menu::messages.action.delete') }}</div>
                <p class="mc-form-help" style="margin:0;">{{ trans('menu::messages.form.delete_help') }}</p>
            </div>

            <form method="POST"
                  action="{{ route('plugin.acelle.menu.custom.destroy', ['item' => $item->id]) }}"
                  data-menu-confirm="{{ trans('menu::messages.confirm.delete_custom') }}">
                @csrf
                <input type="hidden" name="locale" value="{{ $locale }}">
                <button type="submit" class="mc-btn mc-btn-danger-ghost">
                    {{ trans('menu::messages.action.delete') }}
                </button>
            </form>
        </div>
    @endif
</div>
