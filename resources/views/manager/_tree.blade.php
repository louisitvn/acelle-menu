{{--
    Menu Manager — the tree.

    PURE HTML. There is deliberately NO <script> tag anywhere in this file:
    every behaviour is delegated from `[data-menu-manager]` in
    manager/index.blade.php's @section('scripts'). That rule exists because a
    partial like this one can be re-rendered through innerHTML, which never
    executes inline scripts.

    INPUT (see the contract block at the top of manager/index.blade.php):
      $view  \Acelle\Menu\Dto\ManagerView

    WHAT A ROW SHOWS, and why each part is here:
      · the label as it renders TODAY, resolved the way NavRenderer resolves it
        (this language's override → the shared "every language" one → the
        built-in wording), plus the built-in wording underneath WHEN THE TWO
        DIFFER — so a rename is visible as a rename, not as a different item,
        and a node renamed only in German is not captioned "Originally: …" with
        the very word it still shows in English;
      · the key, monospace, because it is the string that survives upgrades and
        the string an operator quotes to support;
      · the source — built in / from a named plugin / added by you;
      · the gate sentence EXACTLY as core produced it. This view never derives,
        re-words or evaluates a visibility condition (§12 assigns gate strings
        to core);
      · hidden / renamed / moved / deprecated-key state;
      · the active patterns — READ-ONLY for core items, rendered as
        "Highlights on: …" per ruling D5; editable ones say so and are edited
        in the node form, not inline.

    ORDERING, and how it degrades with JS off:
      · Every node carries a hidden `ordered_keys[]` input that sits INSIDE its
        own row, so moving the row in the DOM moves its position in the payload
        — the JS never maintains a parallel list that can drift.
      · Items: one <form> per group, posting group_key + ordered_keys[].
      · Groups: ONE out-of-line <form id="mn-group-order"> that the group
        headers' controls join through the HTML `form=` attribute. Nesting the
        group form around the item forms is not legal HTML, and the `form=`
        attribute is exactly the escape hatch for it. Form-associated controls
        are submitted in DOCUMENT TREE ORDER, which is what makes dragging a
        whole group card rewrite the group order correctly.
      · With JS OFF the ↑/↓ controls are real submit buttons: they post
        `move_up=<key>` / `move_down=<key>` alongside the current order, and the
        server performs the single-step move. Nothing here is a control that
        silently does nothing without JS.
--}}

@php
    /**
     * Group the flat catalog rows into render order. Presentation-only
     * regrouping of a list the service already ordered — no decision is taken
     * here, which is why it is allowed to live in the view.
     *
     * $view->rows arrives as: group row, its item rows, next group row, …
     */
    $tree = [];

    foreach ($view->rows as $row) {
        if ($row->isGroup) {
            $tree[$row->key] = ['group' => $row, 'items' => []];

            continue;
        }

        // parentKey is non-null for every item by the CatalogRow shape (an item
        // is only ever emitted inside its group). Indexing directly rather than
        // guarding: an item without a parent is corruption, and the undefined
        // key error naming it is the honest answer.
        $tree[$row->parentKey]['items'][] = $row;
    }
@endphp

@if (empty($tree))
    <div class="mc-card">
        <div class="mc-empty-state">
            <div class="mc-empty-illustration">
                {{-- Unique metaphor for this page: an empty menu column. --}}
                <svg viewBox="0 0 160 120" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <rect x="30" y="18" width="58" height="84" rx="8"
                          fill="var(--color-card-bg)" stroke="var(--color-text-disabled)" stroke-width="1.5"/>
                    <path d="M42 38h34M42 52h34M42 66h22" stroke="var(--color-border-strong)"
                          stroke-width="2.5" stroke-linecap="round"/>
                    <rect x="96" y="34" width="34" height="10" rx="5"
                          fill="var(--color-teal)" opacity="0.2"/>
                    <rect x="96" y="52" width="26" height="10" rx="5"
                          fill="var(--color-teal)" opacity="0.15"/>
                    <circle cx="118" cy="80" r="10" fill="var(--color-teal)" opacity="0.15"/>
                    <path d="M118 75v10M113 80h10" stroke="var(--color-teal)"
                          stroke-width="2" stroke-linecap="round"/>
                </svg>
            </div>
            <div class="mc-empty-state-title">{{ trans('menu::messages.tree.empty') }}</div>
            <div class="mc-empty-state-text">{{ trans('menu::messages.tree.empty_help') }}</div>
        </div>
    </div>
@else

    {{-- The group-order form. Declared BEFORE the cards so the controls that
         join it through `form=` are all later in tree order; the browser still
         collects them in document order regardless. --}}
    <form id="mn-group-order"
          method="POST"
          action="{{ route('plugin.acelle.menu.order.store', ['surface' => $view->surface->value]) }}">
        @csrf
        {{-- The language the tree is being read in, carried back so the save
             returns to it rather than to the admin's own. --}}
        <input type="hidden" name="locale" value="{{ $view->locale }}">
        {{-- Empty group_key = "this payload orders the GROUPS themselves",
             the same spelling the writer uses for the group scope. --}}
        <input type="hidden" name="group_key" value="">
    </form>

    <div class="mn-tree" data-menu-tree>
        @foreach ($tree as $groupKey => $node)
            @php($group = $node['group'])

            <section class="mc-card mn-group {{ $group->hidden() ? 'is-hidden-node' : '' }}"
                     data-menu-node
                     data-menu-key="{{ $group->key }}"
                     data-menu-is-group="1"
                     {{-- A null label is the DECLARED state of the two heading-less
                          groups (home, api), not a missing value. --}}
                     aria-label="{{ $group->effectiveLabel ?? trans('menu::messages.tree.group_unnamed') }}">

                {{-- The group's own position in the surface. Lives outside the
                     item <form> and joins the group-order form by id. --}}
                <input type="hidden" name="ordered_keys[]" value="{{ $group->key }}" form="mn-group-order">

                <header class="mn-group-head {{ $group->hidden() ? 'is-hidden-node' : '' }}">
                    <span class="mn-handle" data-menu-handle aria-hidden="true">
                        @include('refactor.components.icons.mc-icon', ['icon' => 'move', 'size' => 16])
                    </span>

                    <div class="mn-group-head-text">
                        <div class="mn-group-name">
                            {{-- Only the stand-in name is italic and muted, not the
                                 badges beside it. --}}
                            <span class="mn-group-label {{ $group->effectiveLabel === null ? 'is-unnamed' : '' }}">{{ $group->effectiveLabel ?? trans('menu::messages.tree.group_unnamed') }}</span>

                            <span class="mc-badge mc-badge-default mc-badge-sm">
                                @include('refactor.components.icons.mc-icon', ['icon' => 'layers', 'size' => 12])
                                {{ trans('menu::messages.tree.group') }}
                            </span>

                            @include('menu::manager._badges', ['row' => $group])
                        </div>

                        {{-- rewordedHere(), NOT renamed: a section renamed only in
                             German still reads "Audience" in the English tree, and
                             "Originally: Audience" under the word "Audience" states
                             a difference that is not there. See ManagerRow. --}}
                        @if ($group->rewordedHere())
                            <div class="mn-row-original">
                                {{ trans('menu::messages.tree.declared_label', ['label' => $group->declaredLabel]) }}
                            </div>
                        @endif

                        {{-- The key and what decides the section's visibility, on
                             ONE line.

                             gateSentence is null for every group BY INVARIANT — a
                             group carries no visibility predicate. That is a
                             declared state with its own sentence, not a missing
                             value to paper over. --}}
                        <div class="mn-row-meta">
                            <span class="mn-key">{{ $group->key }}</span>
                            <span class="mn-gate">{{ trans('menu::messages.tree.group_gate') }}</span>
                        </div>
                    </div>

                    <div class="mn-row-actions">
                        <button type="submit"
                                form="mn-group-order"
                                name="move_up"
                                value="{{ $group->key }}"
                                class="mc-btn mc-btn-ghost mc-btn-sm mn-move"
                                data-menu-move="up"
                                data-menu-move-for="{{ $group->key }}"
                                aria-label="{{ trans('menu::messages.action.move_up') }}"
                                title="{{ trans('menu::messages.action.move_up') }}">
                            @include('refactor.components.icons.mc-icon', ['icon' => 'chevron-up', 'size' => 16])
                        </button>

                        <button type="submit"
                                form="mn-group-order"
                                name="move_down"
                                value="{{ $group->key }}"
                                class="mc-btn mc-btn-ghost mc-btn-sm mn-move"
                                data-menu-move="down"
                                data-menu-move-for="{{ $group->key }}"
                                aria-label="{{ trans('menu::messages.action.move_down') }}"
                                title="{{ trans('menu::messages.action.move_down') }}">
                            @include('refactor.components.icons.mc-icon', ['icon' => 'chevron-down', 'size' => 16])
                        </button>

                        {{-- Add an entry INTO THIS SECTION. The page-level "New
                             entry" button exists too, but it opens a form whose
                             anchor defaults to nothing, so an admin looking at
                             one section had to re-find it in a list of every
                             node on the surface. This carries the section with
                             it. It is only a prefill — the anchor select on the
                             form is unchanged and still free. --}}
                        <a href="{{ route('plugin.acelle.menu.custom.create', [
                                    'surface'    => $view->surface->value,
                                    'locale'     => $view->locale,
                                    'anchor_key' => $group->key,
                                ]) }}"
                           class="mc-btn mc-btn-ghost mc-btn-sm"
                           data-menu-panel
                           data-menu-panel-title="{{ trans('menu::messages.action.add_entry_here') }}"
                           data-menu-panel-subtitle="{{ $group->effectiveLabel ?? $group->key }}">
                            {{ trans('menu::messages.action.add_entry') }}
                        </a>

                        <a href="{{ route('plugin.acelle.menu.node.edit', ['surface' => $view->surface->value, 'key' => $group->key, 'locale' => $view->locale]) }}"
                           class="mc-btn mc-btn-secondary mc-btn-sm"
                           data-menu-panel
                           data-menu-panel-title="{{ $group->effectiveLabel ?? trans('menu::messages.tree.group_unnamed') }}"
                           data-menu-panel-subtitle="{{ $group->key }}">
                            {{ trans('menu::messages.action.edit') }}
                        </a>

                        @if ($group->isCustom)
                            <a href="{{ route('plugin.acelle.menu.custom.edit', ['item' => $group->customItemId, 'locale' => $view->locale]) }}"
                               class="mc-btn mc-btn-ghost mc-btn-sm"
                               data-menu-panel
                               data-menu-panel-title="{{ trans('menu::messages.action.custom_settings') }}"
                               data-menu-panel-subtitle="{{ $group->key }}">
                                {{ trans('menu::messages.action.custom_settings') }}
                            </a>
                        @endif
                    </div>
                </header>

                {{-- Item order for THIS group. One form, one explicit save. --}}
                <form method="POST"
                      action="{{ route('plugin.acelle.menu.order.store', ['surface' => $view->surface->value]) }}"
                      data-menu-item-order>
                    @csrf
                    <input type="hidden" name="locale" value="{{ $view->locale }}">
                    <input type="hidden" name="group_key" value="{{ $group->key }}">

                    @if (empty($node['items']))
                        <p class="mn-row" style="color:var(--color-text-muted);font-size:var(--text-sm);">
                            {{ trans('menu::messages.tree.group_empty') }}
                        </p>
                    @else
                        <ul class="mn-rows" data-menu-rows>
                            @foreach ($node['items'] as $item)
                                {{-- offMenu(), not hidden(): the row is dimmed when the
                                     customer will not see it FOR ANY REASON, which
                                     includes its whole section being tombstoned. The
                                     badges still distinguish the two causes. --}}
                                <li class="mn-row {{ $item->offMenu() ? 'is-hidden-node' : '' }}"
                                    data-menu-node
                                    data-menu-key="{{ $item->key }}"
                                    data-menu-group="{{ $group->key }}"
                                    data-menu-is-group="0">

                                    <input type="hidden" name="ordered_keys[]" value="{{ $item->key }}">

                                    <span class="mn-handle" data-menu-handle aria-hidden="true">
                                        @include('refactor.components.icons.mc-icon', ['icon' => 'move', 'size' => 16])
                                    </span>

                                    <span class="mn-row-icon">
                                        {{-- Read straight through. NavShapes lists `icon`
                                             in ITEM_REQUIRED, so an item without one is a
                                             malformed node, and rendering a stand-in icon
                                             would hide that behind something plausible.
                                             ManagerRow types it nullable only because a
                                             GROUP declares no icon, and a group never
                                             reaches this line. --}}
                                        @include('refactor.components.icons.mc-icon', [
                                            'icon' => $item->icon,
                                            'size' => 18,
                                        ])
                                    </span>

                                    <div class="mn-row-body">
                                        <div class="mn-row-name">
                                            {{-- Not null-coalesced: `label_key` is
                                                 ITEM_REQUIRED, so an item always
                                                 previews to something. Only a GROUP
                                                 may be label-less. --}}
                                            <span>{{ $item->effectiveLabel }}</span>
                                            @include('menu::manager._badges', ['row' => $item])

                                            {{-- The visibility condition, as a badge on the
                                                 name line. The sentence is core's, never
                                                 evaluated or re-derived here; only its closing
                                                 full stop is dropped, because a badge is a
                                                 label, not a sentence — the whole sentence is
                                                 the tooltip.

                                                 SUPPRESSED inside a tombstoned section. The
                                                 sentence is still TRUE of the item's own gate —
                                                 but the item does not render at all, so
                                                 "Always visible" next to it states the opposite
                                                 of what the customer sees. The muted chip
                                                 _badges prints says why instead. --}}
                                            @if ($item->gateSentence !== null && !$item->inHiddenSection)
                                                <span class="mc-badge mc-badge-sm mn-badge-tint mn-tone-green mn-gate-badge"
                                                      title="{{ $item->gateSentence }}">
                                                    @include('refactor.components.icons.mc-icon', ['icon' => 'eye', 'size' => 12])
                                                    {{ rtrim($item->gateSentence, '.') }}
                                                </span>
                                            @endif
                                        </div>

                                        {{-- Same rule as the section header above. --}}
                                        @if ($item->rewordedHere())
                                            <div class="mn-row-original">
                                                {{ trans('menu::messages.tree.declared_label', ['label' => $item->declaredLabel]) }}
                                            </div>
                                        @endif

                                        {{-- The key and where the entry highlights, on ONE
                                             line. --}}
                                        <div class="mn-row-meta">
                                            <span class="mn-key">{{ $item->key }}</span>

                                            <span class="mn-active">
                                                <span>{{ trans('menu::messages.tree.highlights_on_label') }}</span>
                                                @forelse ($item->active as $pattern)
                                                    <code>{{ $pattern }}</code>
                                                @empty
                                                    <span>{{ trans('menu::messages.tree.highlights_none') }}</span>
                                                @endforelse

                                                @unless ($item->editableActive)
                                                    {{-- READ-ONLY for built-in items. Saying so here,
                                                         next to the value, is the whole reason the
                                                         node form disables the field rather than
                                                         hiding it. --}}
                                                    <span>· {{ trans('menu::messages.tree.active_readonly') }}</span>
                                                @endunless
                                            </span>
                                        </div>
                                    </div>

                                    <div class="mn-row-actions">
                                        <button type="submit"
                                                name="move_up"
                                                value="{{ $item->key }}"
                                                class="mc-btn mc-btn-ghost mc-btn-sm mn-move"
                                                data-menu-move="up"
                                                data-menu-move-for="{{ $item->key }}"
                                                aria-label="{{ trans('menu::messages.action.move_up') }}"
                                                title="{{ trans('menu::messages.action.move_up') }}">
                                            @include('refactor.components.icons.mc-icon', ['icon' => 'chevron-up', 'size' => 16])
                                        </button>

                                        <button type="submit"
                                                name="move_down"
                                                value="{{ $item->key }}"
                                                class="mc-btn mc-btn-ghost mc-btn-sm mn-move"
                                                data-menu-move="down"
                                                data-menu-move-for="{{ $item->key }}"
                                                aria-label="{{ trans('menu::messages.action.move_down') }}"
                                                title="{{ trans('menu::messages.action.move_down') }}">
                                            @include('refactor.components.icons.mc-icon', ['icon' => 'chevron-down', 'size' => 16])
                                        </button>

                                        <a href="{{ route('plugin.acelle.menu.node.edit', ['surface' => $view->surface->value, 'key' => $item->key, 'locale' => $view->locale]) }}"
                                           class="mc-btn mc-btn-secondary mc-btn-sm"
                                           data-menu-panel
                                           data-menu-panel-title="{{ $item->effectiveLabel }}"
                                           data-menu-panel-subtitle="{{ $item->key }}">
                                            {{ trans('menu::messages.action.edit') }}
                                        </a>

                                        @if ($item->isCustom)
                                            <a href="{{ route('plugin.acelle.menu.custom.edit', ['item' => $item->customItemId, 'locale' => $view->locale]) }}"
                                               class="mc-btn mc-btn-ghost mc-btn-sm"
                                               data-menu-panel
                                               data-menu-panel-title="{{ trans('menu::messages.action.custom_settings') }}"
                                               data-menu-panel-subtitle="{{ $item->key }}">
                                                {{ trans('menu::messages.action.custom_settings') }}
                                            </a>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    {{-- No entries, no order to save. The bar used to render for
                         an empty section too, and its button could only ever
                         fail: with no rows there is no `ordered_keys[]` to post,
                         so the request refused it as "the ordered keys field is
                         required" — a validation message about a field the admin
                         never saw, for an action that was never possible. The
                         honest fix is not to offer the button.

                         The two note strings live on the element rather than in
                         the script, so the wording stays translatable and the
                         script stays free of copy. --}}
                    @if (!empty($node['items']))
                        <div class="mn-order-bar"
                             data-menu-order-bar
                             data-menu-note-clean="{{ trans('menu::messages.tree.order_hint') }}"
                             data-menu-note-dirty="{{ trans('menu::messages.tree.order_unsaved') }}">
                            <span class="mn-order-bar-note" data-menu-order-note>
                                {{ trans('menu::messages.tree.order_hint') }}
                            </span>
                            <button type="submit" name="save_order" value="1" class="mc-btn mc-btn-secondary mc-btn-sm">
                                {{ trans('menu::messages.action.save_order') }}
                            </button>
                        </div>
                    @endif
                </form>
            </section>
        @endforeach
    </div>

    <div class="mn-groups-order-bar"
         data-menu-order-bar
         data-menu-order-scope="groups"
         data-menu-note-clean="{{ trans('menu::messages.tree.group_order_hint') }}"
         data-menu-note-dirty="{{ trans('menu::messages.tree.order_unsaved') }}">
        <span class="mn-order-bar-note" data-menu-order-note>{{ trans('menu::messages.tree.group_order_hint') }}</span>
        <button type="submit" form="mn-group-order" name="save_order" value="1" class="mc-btn mc-btn-secondary mc-btn-sm">
            {{ trans('menu::messages.action.save_group_order') }}
        </button>
    </div>
@endif
