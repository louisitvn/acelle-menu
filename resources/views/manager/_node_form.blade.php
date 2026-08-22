{{--
    Menu Manager — edit ONE node that the menu already declares.

    Rendered in two places, unchanged:
      · as the side-panel body (AJAX fragment) — the JS path;
      · inside manager/edit.blade.php (a full admin page) — the no-JS path, and
        the page an admin lands on if they open the Edit link in a new tab.
    It therefore extends nothing and contains no <script>; the parent page wires
    it through McMenuManager.mountForm().

    INPUT:
      $row           \Acelle\Menu\Dto\ManagerRow      the node being edited
      $surface       \App\Services\Nav\NavSurface
      $locales       list<array{code:string,name:string}>   Language::active()
      $locale        string   the language the tree was being read in; posted
                             back so a save returns there
      $visibility    string   STORED visibility instruction, one of
                             UpdateNodeRequest::VISIBILITY. 'inherit' when the
                             node was never edited
      $labels        array<string,mixed>    STORED label overrides; [] when the
                             node was never renamed. Keyed by locale code plus
                             the reserved LabelMap::EVERY_LANGUAGE ('*'), which
                             means "this label, in every language". Values are
                             `mixed` because the column is JSON and a
                             hand-edited row can hold anything — LabelMap::box()
                             is what keeps that off the page.
      $iconOverride  ?string                STORED icon override; null = the node
                                            still uses the icon it declares
      $groups        list<array{key:string,label:string}>   move-to-group targets
      $movedTo       ?string                STORED moved_to_group; null = not moved
      $movable       bool     may this node change section at all? FALSE for every
                              built-in item — the platform ties a built-in key to
                              its section, so the control is replaced by the reason

    WHAT THIS FORM WILL NOT DO
      There is no visibility control here and there will not be one.
      NavTree::set() refuses `visible` and `gate_key`, so no override can unhide
      a plan-gated page — and the gate sentence below is printed, never edited.
--}}

<div data-menu-form>

    @include('menu::manager._errors')

    {{-- ── Identity, read-only ──────────────────────────────────────────────
         An admin editing a menu entry needs to know exactly which node they
         have, because two entries can carry the same words in the same locale.
    --}}
    <div class="mc-side-panel-section">
        <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_identity') }}</div>

        <div class="mn-row-name" style="margin-bottom:var(--space-2);">
            <span>{{ $row->effectiveLabel ?? trans('menu::messages.tree.group_unnamed') }}</span>
            @include('menu::manager._badges', ['row' => $row])
        </div>

        <div class="mn-form-readonly">{{ $row->key }}</div>

        {{-- The gate sentence core produced, verbatim. A group has none by
             invariant, which is its own sentence rather than a blank. --}}
        <p class="mn-gate" style="margin-top:var(--space-2);">
            {{ $row->gateSentence ?? trans('menu::messages.tree.group_gate') }}
        </p>
    </div>

    <form method="POST"
          action="{{ route('plugin.acelle.menu.node.update', ['surface' => $surface->value]) }}">
        @csrf
        {{-- The language this page is being read in, carried back so the save
             returns to it rather than to the admin's own. --}}
        <input type="hidden" name="locale" value="{{ $locale }}">
        <input type="hidden" name="key" value="{{ $row->key }}">

        {{-- ── Visibility in the menu ───────────────────────────────────── --}}
        <div class="mc-side-panel-section">
            <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_visibility') }}</div>

            {{-- THREE radios, not a switch, because the instruction has three
                 values and a switch can only carry two:

                   inherit  leave it to whoever declared the entry (the state of
                            every untouched node);
                   hidden   the administrator hides it;
                   shown    the administrator INSISTS it is shown, overruling a
                            plugin that hides it. Not "the off position": the
                            plugin hides the entry again on every render, so
                            "no opinion" would leave it hidden for ever.

                 This screen used to show a DISABLED switch plus a paragraph
                 apologising that an entry another plugin hid could be neither
                 attributed nor restored. Both halves of that apology are now
                 false — the platform tombstones instead of deleting, so the
                 hider is named on the badge above and the Menu Manager, which
                 runs last, can overrule it. --}}
            @php
                /** @var list<string> $hiders every OTHER contributor that hid this node */
                $hiders = $row->hiddenByOthers();
                $chosen = old('visibility', $visibility);
            @endphp

            @foreach (\Acelle\Menu\Requests\UpdateNodeRequest::VISIBILITY as $choice)
                <label class="mc-radio" style="display:block;margin-bottom:var(--space-2);">
                    <input type="radio"
                           class="mc-radio-input"
                           name="visibility"
                           value="{{ $choice }}"
                           {{ $chosen === $choice ? 'checked' : '' }}>
                    <span class="mc-radio-label">{{ trans('menu::messages.form.visibility_' . $choice) }}</span>
                </label>
            @endforeach

            @if ($hiders !== [])
                {{-- Amber, and it NAMES them. The "always shown" option above is
                     what overrules it. --}}
                <div class="mc-alert mc-alert-warning" style="margin-top:var(--space-3);">
                    <div class="mc-alert-icon">
                        @include('refactor.components.icons.mc-icon', ['icon' => 'eye-off', 'size' => 18])
                    </div>
                    <div class="mc-alert-content">
                        <div class="mc-alert-text">
                            {{ trans('menu::messages.form.hidden_by_other', ['who' => implode(', ', $hiders)]) }}
                        </div>
                    </div>
                </div>
            @else
                <p class="mc-form-help">{{ trans('menu::messages.form.hidden_help') }}</p>
            @endif
        </div>

        {{-- ── Wording ──────────────────────────────────────────────────────
             ONE box on show, and it means EVERY language.

             This section used to render a box for every installed language at
             once — nineteen of them here — with nothing that meant "all of
             them". Which language an admin renamed was then an accident of
             which box they happened to fill: an automated test filled the
             alphabetically first one (Czech), believed it had renamed the menu,
             and the English sidebar was of course unchanged. The shared box
             posts under LabelMap::EVERY_LANGUAGE ('*'); the per-language boxes
             are still here, behind a disclosure, for the admin who genuinely
             wants a different word in German.
        --}}
        @php
            /** The key the shared box posts under, and the length every box allows. */
            $sharedKey = \Acelle\Menu\Support\LabelMap::EVERY_LANGUAGE;
            $maxLabel  = \Acelle\Menu\Support\LabelMap::MAX_LENGTH;

            /**
             * Every box's value. old() first — a refused save wins, INCLUDING a
             * box the admin deliberately emptied — then what is stored.
             *
             * old('labels.*') here reads the LITERAL key '*': Arr::get walks
             * dotted segments and does not expand wildcards. Only the
             * validation rule list spells `labels.*` as "every element".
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
             * What a language left blank will fall back to WHEN THIS FORM IS
             * SAVED — the shared box as it now reads, else the built-in wording.
             * Printed as the placeholder so "inherits the shared name" and
             * "happens to be spelled the same" are different things on screen.
             */
            $inherited = \Acelle\Menu\Support\LabelMap::inheritedFrom($sharedBox, $row->declaredLabel);

            /**
             * OPEN on load when the admin already has a per-language wording of
             * their own: coming back to a node you customised and not seeing the
             * customisation is how it gets silently overwritten by the next
             * save. Open too when a label was refused, because a refusal folded
             * out of sight cannot be acted on.
             */
            $languagesOpen = array_filter($languageBoxes, static fn (string $v): bool => $v !== '') !== []
                || $errors->has('labels')
                || $errors->has('labels.*');
        @endphp

        <div class="mc-side-panel-section">
            <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_wording') }}</div>

            <div class="mc-form-group">
                <label class="mc-form-label" for="mn-label-shared">
                    {{ trans('menu::messages.form.label_shared') }}
                </label>

                <input type="text"
                       class="mc-form-input"
                       id="mn-label-shared"
                       name="labels[{{ $sharedKey }}]"
                       data-menu-shared-label
                       maxlength="{{ $maxLabel }}"
                       value="{{ $sharedBox }}"
                       {{-- Blank is the real, normal state "this node was never
                            renamed"; the built-in wording then shows in grey. --}}
                       placeholder="{{ $row->declaredLabel ?? '' }}">

                <p class="mc-form-help">{{ trans('menu::messages.form.label_shared_help') }}</p>
            </div>

            {{-- A NATIVE <details>, which is what the platform's mc-explainer
                 already is (components.css C23). Deliberately not
                 mc-collapsible-card: that one folds with JavaScript and its
                 panel cannot be opened without it, and these are real inputs an
                 admin must be able to reach on the no-JS page. `open` is
                 rendered server-side, so the panel never paints shut over a
                 value or an error. --}}
            <details class="mc-explainer mc-explainer-sm mn-form-languages" {{ $languagesOpen ? 'open' : '' }}>
                <summary>{{ trans('menu::messages.form.other_languages') }}</summary>

                <div class="mc-explainer-body">
                    <p>{{ trans('menu::messages.form.other_languages_help') }}</p>

                    <div class="mn-form-locales">
                        @foreach ($locales as $language)
                            <div class="mc-form-group">
                                <label class="mc-form-label" for="mn-label-{{ $language['code'] }}">
                                    {{ $language['name'] }}
                                </label>

                                <input type="text"
                                       class="mc-form-input"
                                       id="mn-label-{{ $language['code'] }}"
                                       name="labels[{{ $language['code'] }}]"
                                       data-menu-language-label
                                       maxlength="{{ $maxLabel }}"
                                       value="{{ $languageBoxes[$language['code']] }}"
                                       {{-- The word this language ACTUALLY gets
                                            if the box stays empty. Null only for
                                            a heading-less section, which has no
                                            wording to inherit. --}}
                                       placeholder="{{ $inherited ?? '' }}">
                            </div>
                        @endforeach
                    </div>
                </div>
            </details>
        </div>

        {{-- ── Icon. Groups declare none, so the field is not rendered for
             them rather than rendered and ignored. ─────────────────────── --}}
        @unless ($row->isGroup)
            <div class="mc-side-panel-section">
                <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_appearance') }}</div>

                <div class="mc-form-group">
                    <label class="mc-form-label" for="mn-icon">{{ trans('menu::messages.form.icon') }}</label>

                    {{-- A combobox, not a select: the platform renders a fixed
                         set of bespoke icons AND accepts any Material Symbols
                         ligature. Suggesting the first while still accepting the
                         second is exactly what NavIcons::assertRenderable()
                         allows, and the server re-checks it either way. --}}
                    <input type="text"
                           class="mc-form-input"
                           id="mn-icon"
                           name="icon"
                           list="mn-icon-names"
                           maxlength="64"
                           {{-- A null $iconOverride is the real state "the admin
                                never changed this icon"; the field is then empty
                                and the declared icon shows as the placeholder.
                                $row->icon itself is NOT coalesced — this block is
                                inside @unless($row->isGroup) and an item always
                                declares one. --}}
                           value="{{ old('icon', $iconOverride ?? '') }}"
                           placeholder="{{ $row->icon }}">

                    <datalist id="mn-icon-names">
                        @foreach (\App\Services\Nav\NavIcons::MC_ICON_NAMES as $name)
                            <option value="{{ $name }}"></option>
                        @endforeach
                    </datalist>

                    <p class="mc-form-help">{{ trans('menu::messages.form.icon_help') }}</p>
                </div>
            </div>
        @endunless

        {{-- ── Placement. A group has no parent, so "move to group" is not
             offered for one — the writer refuses it too. ────────────────── --}}
        @unless ($row->isGroup)
            <div class="mc-side-panel-section">
                <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_placement') }}</div>

                {{-- A BUILT-IN entry cannot change section, and the control is
                     not rendered for one. The platform ties a built-in entry's
                     identifier to its section (NavTree::assertItemKeyShape:
                     `sending.blacklist` is only well-formed inside `sending`),
                     while NavTree::move() performs no such check — it builds the
                     moved tree and NavBuilder refuses it afterwards, rolling
                     back EVERY override this plugin made. Offering the select
                     here reported success and then silently disabled the whole
                     Menu Manager until somebody found the row. The reason is
                     printed in place of the control rather than the control
                     being quietly absent. --}}
                @if ($movable)
                    <div class="mc-form-group">
                        <label class="mc-form-label" for="mn-move-to-group">{{ trans('menu::messages.form.move_to_group') }}</label>

                        <select class="mc-form-select" id="mn-move-to-group" name="moved_to_group">
                            <option value="">{{ trans('menu::messages.form.move_to_group_none') }}</option>
                            @foreach ($groups as $group)
                                <option value="{{ $group['key'] }}"
                                        {{ old('moved_to_group', $movedTo ?? '') === $group['key'] ? 'selected' : '' }}>
                                    {{ $group['label'] }} — {{ $group['key'] }}
                                </option>
                            @endforeach
                        </select>

                        <p class="mc-form-help">{{ trans('menu::messages.form.move_to_group_help') }}</p>
                    </div>
                @else
                    <p class="mn-gate">{{ trans('menu::messages.form.move_to_group_fixed') }}</p>
                @endif
            </div>
        @endunless

        {{-- ── Highlighting. EDITABLE for custom and plugin items; READ-ONLY
             for built-in ones (ruling D5). The read-only case is SHOWN, not
             hidden: an admin has to be able to see what a built-in item
             highlights on even though they cannot change it. ─────────────── --}}
        @unless ($row->isGroup)
            <div class="mc-side-panel-section">
                <div class="mc-side-panel-section-title">{{ trans('menu::messages.form.section_highlighting') }}</div>

                @if ($row->editableActive)
                    <div class="mc-form-group">
                        <label class="mc-form-label" for="mn-active-field">{{ trans('menu::messages.form.active_patterns') }}</label>

                        <div class="mc-tag-input"
                             data-mc-tag-input
                             data-name="active[]"
                             data-value="{{ implode(',', $row->active) }}">
                            <div class="mc-tag-input-chips" data-mc-tag-chips></div>
                            <input type="text"
                                   class="mc-tag-input-field"
                                   id="mn-active-field"
                                   data-mc-tag-field
                                   placeholder="{{ trans('menu::messages.form.active_patterns_placeholder') }}">
                        </div>

                        <p class="mc-form-help">{{ trans('menu::messages.form.active_patterns_help') }}</p>
                    </div>
                @else
                    <p class="mn-gate">{{ trans('menu::messages.tree.active_readonly') }}</p>

                    <div class="mn-form-readonly">
                        @forelse ($row->active as $pattern)
                            <span>{{ $pattern }}</span>
                        @empty
                            <span>{{ trans('menu::messages.tree.highlights_none') }}</span>
                        @endforelse
                    </div>
                @endif
            </div>
        @endunless

        <div class="mn-form-actions">
            <button type="submit" class="mc-btn mc-btn-primary">
                {{ trans('menu::messages.action.save') }}
            </button>

            <a href="{{ route('plugin.acelle.menu.surface', ['surface' => $surface->value]) }}"
               class="mc-btn mc-btn-ghost"
               data-menu-cancel>
                {{ trans('menu::messages.action.cancel') }}
            </a>
        </div>
    </form>

    {{-- ── Reset ────────────────────────────────────────────────────────────
         Its own <form>, because a form cannot post to two actions and because
         "throw my customisation away" must never ride along with "save my
         customisation". Deleting the override row restores exactly what the
         application declares — the node itself is untouched.
    --}}
    <div class="mn-form-danger-zone">
        <div>
            <div class="mc-form-label">{{ trans('menu::messages.action.reset') }}</div>
            <p class="mc-form-help" style="margin:0;">{{ trans('menu::messages.form.reset_help') }}</p>
        </div>

        <form method="POST"
              action="{{ route('plugin.acelle.menu.node.reset', ['surface' => $surface->value]) }}"
              data-menu-confirm="{{ trans('menu::messages.confirm.reset') }}">
            @csrf
            <input type="hidden" name="locale" value="{{ $locale }}">
            <input type="hidden" name="key" value="{{ $row->key }}">
            <button type="submit" class="mc-btn mc-btn-danger-ghost">
                {{ trans('menu::messages.action.reset') }}
            </button>
        </form>
    </div>
</div>
