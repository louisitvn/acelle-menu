@extends('refactor.layouts.admin')

{{--
 |=============================================================================
 | Menu Manager — the page.
 |=============================================================================
 |
 | Route:  plugin.acelle.menu.surface  @  /plugins/acelle/menu/surface/{surface}
 | Layout: refactor.layouts.admin (this is an ADMIN page; it links to no
 |         customer route, and no customer view links here — the isolation rule).
 |
 |-----------------------------------------------------------------------------
 | VIEW DATA CONTRACT — what the controller must pass
 |-----------------------------------------------------------------------------
 |
 |  $view          \Acelle\Menu\Dto\ManagerView
 |  $assetVersion  string   plugin version from composer.json; cache-buster only
 |  $locales       list<array{code:string,name:string}>   the enabled languages,
 |                 for the selector that decides which language the tree is
 |                 drawn in. The chosen one is $view->locale.
 |
 |  Everything below is the SHIPPED src/Dto contract, not an assumption —
 |  ManagerView, ManagerRow, AttentionRow and AttentionKind as they stand.
 |
 |  ManagerView:
 |      NavSurface                  $surface
 |      string                      $locale
 |      list<ManagerRow>            $rows      render order: a group, then its items
 |      list<AttentionRow>          $attention
 |      Collection<int, NavFault>   $faults    an Eloquent Collection, not an array
 |      int                         $openFaultCount
 |      list<string>                $liveKeys  the "Migrate to…" options
 |      ->hasAttention(): bool
 |
 |  ManagerRow carries $hiddenBy: every contributor that has tombstoned the
 |  node, in chain order, straight off CatalogRow.hidden_by —
 |      ->hiddenByAdmin()   the administrator hid it themselves, through this
 |                          plugin; the grey badge
 |      ->hiddenByOthers()  the OTHER contributors, by name; one amber chip each
 |      ->hidden()          hidden by anyone — drives the dimmed row styling
 |      ->unhideable()      TRUE for any hide. This plugin runs last, so its
 |                          unhide() is the final word (design §8.4 point 6)
 |
 |  AttentionRow carries an AttentionKind ENUM, and the panel takes its sentence
 |  and its severity from that enum's own total match()es (messageKey(),
 |  isError()) rather than restating the taxonomy in Blade.
 |
 |-----------------------------------------------------------------------------
 | WHAT THIS PAGE PROMISES, AND WHAT IT REFUSES TO PRETEND
 |-----------------------------------------------------------------------------
 |
 |  · Hiding is presentation; the route policy is the access control. The page
 |    carries no banner saying so (removed 2026-12-03, at the owner's request);
 |    the sentence sits where the decision is made — the help line under the
 |    edit form's visibility choice (`form.hidden_scope_help`).
 |  · There is NO control anywhere on this page that clears a visibility
 |    predicate. NavTree::set() refuses `visible` and `gate_key` by design and
 |    this UI does not try to work around it.
 |  · A node another contributor hid IS listed, IS attributed by name on an
 |    amber chip, and CAN be put back: the edit form's "always shown" option
 |    overrules it. This page used to list such a node with a dead switch and a
 |    paragraph explaining that the platform recorded neither who nor a way
 |    back; the platform now tombstones instead of deleting, so the chip has
 |    real data behind it and the control does something.
 |
 |-----------------------------------------------------------------------------
 | ROUTE NEEDED THAT BUILD-SPEC §6 DOES NOT YET LIST
 |-----------------------------------------------------------------------------
 |
 |  plugin.acelle.menu.asset.css  →  resources/css/menu-manager.css
 |
 |  Exactly the same self-served pattern as the JS asset route §6 already
 |  defines, and ungated for the same reason. Without it @section('head')
 |  raises RouteNotFoundException — a loud failure, which is the correct
 |  outcome for a missing asset route and much better than a silently unstyled
 |  admin page.
 |
 |-----------------------------------------------------------------------------
 | JS / no-JS
 |-----------------------------------------------------------------------------
 |
 |  Every interaction on this page works with JavaScript disabled:
 |    · ↑ / ↓ are real submit buttons that post move_up/move_down + the order;
 |    · Edit / Item settings are real links to full pages, upgraded to the
 |      side panel by JS;
 |    · Order changes are saved by ONE explicit Save order bar, which appears
 |      at the foot of the window as soon as anything differs from what was
 |      rendered, and posts every changed scope — only those — in one request,
 |      all or nothing. No per-drag AJAX, so a half-applied ordering is not
 |      reachable. Without JS there is nothing to save: each arrow already
 |      saved its one move.
 |  Drag-and-drop is the pointer sugar layered on top, and its handle is not
 |  even rendered until the script marks the tree ready.
 |
 |  All JS lives in @section('scripts') below and in the served
 |  resources/js/menu-manager.js. Neither _tree.blade.php nor
 |  _attention.blade.php contains a <script> tag.
 --}}

@section('title', trans('menu::messages.page.title'))

@section('head')
    <link rel="stylesheet"
          href="{{ route('plugin.acelle.menu.asset.css') }}?v={{ $assetVersion }}">
@endsection

@section('page-header')
    <div class="mc-page-header">
        <div>
            <h1 class="mc-page-title">{{ trans('menu::messages.page.title') }}</h1>
            <p class="mc-page-subtitle">{{ trans('menu::messages.page.subtitle') }}</p>
        </div>

        <div class="mc-page-actions">
            {{-- ── The language this page is ABOUT ───────────────────────────────
                 The Manager edits per-locale wording, so the tree is drawn in ONE
                 language and the header says which, next to the page's other
                 actions. A GET form, because choosing a language is a navigation,
                 not a save — and every POST on this page carries the same value
                 back in a hidden field, so a save returns the admin to the
                 language they were reading rather than to their own.

                 With JS the select submits on change: it is disabled and a
                 spinner shows beside it while the page loads (the page script
                 below). Without JS the Show button in <noscript> does it.

                 Rendered only where there is a choice to make: on a
                 single-language installation the control would be a select with
                 one option.
            --}}
            @if (count($locales) > 1)
                <form method="GET"
                      action="{{ route('plugin.acelle.menu.surface', ['surface' => $view->surface->value]) }}"
                      class="mn-locale-form"
                      data-menu-locale-form>
                    <span class="mn-locale-icon" aria-hidden="true">
                        @include('refactor.components.icons.mc-icon', ['icon' => 'globe', 'size' => 16])
                    </span>

                    <select id="mn-locale"
                            name="locale"
                            class="mc-form-select mc-select-inline"
                            aria-label="{{ trans('menu::messages.page.language') }}"
                            title="{{ trans('menu::messages.page.language') }}"
                            data-menu-locale-select>
                        @foreach ($locales as $choice)
                            <option value="{{ $choice['code'] }}" {{ $choice['code'] === $view->locale ? 'selected' : '' }}>
                                {{ $choice['name'] }}
                            </option>
                        @endforeach
                    </select>

                    <span class="mc-spinner mc-spinner-sm mn-locale-spinner" aria-hidden="true"></span>

                    <noscript>
                        <button type="submit" class="mc-btn mc-btn-secondary mc-btn-sm">
                            {{ trans('menu::messages.action.show_language') }}
                        </button>
                    </noscript>
                </form>
            @endif

            <a href="{{ route('plugin.acelle.menu.custom.create', ['surface' => $view->surface->value, 'locale' => $view->locale]) }}&is_group=0"
               class="mc-btn mc-btn-secondary">
                @include('refactor.components.icons.mc-icon', ['icon' => 'add', 'size' => 16])
                {{ trans('menu::messages.action.new_item') }}
            </a>

            <a href="{{ route('plugin.acelle.menu.custom.create', ['surface' => $view->surface->value, 'locale' => $view->locale]) }}&is_group=1"
               class="mc-btn mc-btn-primary">
                @include('refactor.components.icons.mc-icon', ['icon' => 'layers', 'size' => 16])
                {{ trans('menu::messages.action.new_group') }}
            </a>
        </div>
    </div>
@endsection

@section('content')
<div data-menu-manager
     data-menu-surface="{{ $view->surface->value }}"
     data-menu-confirm-title="{{ trans('menu::messages.confirm.title') }}"
     data-menu-confirm-ok="{{ trans('menu::messages.confirm.ok') }}"
     data-menu-confirm-cancel="{{ trans('menu::messages.confirm.cancel') }}">

    {{-- ── Surface tabs ─────────────────────────────────────────────────────
         One tab per NavSurface::cases(), rendered only when there is more than
         one to choose between: a strip holding a single tab is a label that
         looks like a control. Core declares one surface today, so there is no
         strip; the day it adds more, the tabs appear with no edit here. These
         are plain links (each surface is its own URL), so the container
         deliberately omits `data-mc-tabs`: McTabs would otherwise hijack the
         click and swap a pane that does not exist.
    --}}
    @if (count(\App\Services\Nav\NavSurface::cases()) > 1)
        <div class="mc-tabs mn-surface-tabs" role="tablist">
            @foreach (\App\Services\Nav\NavSurface::cases() as $surface)
                <a class="mc-tab-btn {{ $surface === $view->surface ? 'active' : '' }}"
                   role="tab"
                   aria-selected="{{ $surface === $view->surface ? 'true' : 'false' }}"
                   href="{{ route('plugin.acelle.menu.surface', ['surface' => $surface->value, 'locale' => $view->locale]) }}">
                    @include('refactor.components.icons.mc-icon', ['icon' => 'menu', 'size' => 16])
                    {{ trans($surface->labelKey()) }}
                </a>
            @endforeach
        </div>
    @endif

    {{-- A REFUSED SAVE MUST LOOK LIKE ONE.

         "Save order" and the reset/delete posts all redirect back here on a
         validation failure, and until this partial was included the tree page
         had no error region at all: the refusal landed in the session, nothing
         rendered it, and the admin saw the old order under a page that looked
         like it had just saved. That is the silent-fallback failure mode this
         project forbids, arriving through a missing include rather than through
         a catch block — and it hid a real ordering bug for a whole round of
         testing. --}}
    @include('menu::manager._errors')

    {{-- ── WHO ELSE IS HIDING THINGS ─────────────────────────────────────────
             A one-line ORIENTATION note, and it replaces an apology.

             It used to say that an entry another add-on removed could be
             neither attributed nor restored from here — true while the
             platform's hide() DELETED the node. It tombstones now, so each
             affected ROW carries an amber chip naming its hider and the edit
             form offers "always shown" to overrule it. What is left worth
             saying at the top of the page is WHICH add-ons are doing it, so an
             admin scanning a long tree knows what the amber chips below mean.

             Rendered only when some other contributor actually hides something
             on this surface: it describes a state, and printing it when the
             state does not hold is how a reader learns to skip it.
    --}}
    @php($otherHiders = $view->hiddenByOtherContributors())

    @if ($otherHiders !== [])
        <div class="mn-notes">
            <div class="mc-alert mc-alert-neutral">
                <div class="mc-alert-icon">
                    @include('refactor.components.icons.mc-icon', ['icon' => 'eye-off', 'size' => 18])
                </div>
                <div class="mc-alert-content">
                    <div class="mc-alert-text">
                        {{ trans('menu::messages.doctrine.hidden_by_addons', ['who' => implode(', ', $otherHiders)]) }}
                    </div>
                </div>
            </div>
        </div>
    @endif

    @include('menu::manager._tree', ['view' => $view])

    <div style="margin-top:var(--space-6);">
        @include('menu::manager._attention', ['view' => $view])
    </div>

    {{-- ── The ONE save for every order change ───────────────────────────────
         Hidden until the page script sees an order that differs from the one
         rendered, then stuck to the foot of the window so it is in view
         wherever the admin moved something. Save posts every changed scope in
         one request (menu-manager.js builds it); Discard puts the rows back
         where they were, in the page — no request, so no spinner.
         Never shown without JS: there is nothing to save then. --}}
    <div class="mn-save-bar"
         data-menu-save-bar
         data-menu-save-url="{{ route('plugin.acelle.menu.order.batch', ['surface' => $view->surface->value]) }}"
         data-menu-locale="{{ $view->locale }}"
         role="region"
         aria-live="polite"
         aria-label="{{ trans('menu::messages.action.save_order') }}">
        <span class="mn-save-bar-note">
            @include('refactor.components.icons.mc-icon', ['icon' => 'info', 'size' => 16])
            {{ trans('menu::messages.savebar.unsaved') }}
        </span>
        <button type="button" class="mc-btn mc-btn-secondary mc-btn-sm" data-menu-discard>
            {{ trans('menu::messages.action.discard_order') }}
        </button>
        <button type="button" class="mc-btn mc-btn-primary mc-btn-sm" data-menu-save>
            {{ trans('menu::messages.action.save_order') }}
        </button>
    </div>
</div>
@endsection

@section('scripts')
    {{-- The platform's tag-input component. The ADMIN layout does not load it
         (the customer and automation layouts do), and the side panel injects the
         node-edit and custom-entry forms into THIS page — so without it the
         highlight-pattern field on those forms is inert. See the same note in
         manager/_form_scripts.blade.php for the full argument. --}}
    <script src="{{ asset('refactor/js/TagInput.js') }}"></script>
    <script src="{{ route('plugin.acelle.menu.asset.js') }}?v={{ $assetVersion }}"></script>
    <script>
        (function () {
            var root = document.querySelector('[data-menu-manager]');

            if (!root) {
                return;
            }

            if (!window.McMenuManager) {
                // The asset route answered with something that is not the
                // module. Say so in the console and stop: the page still works
                // — every control below is a real form — but nobody should be
                // left wondering why dragging does nothing.
                console.warn('[menu] menu-manager.js did not load; keyboard and no-JS controls still work.');
                return;
            }

            McMenuManager.mount(root);

            // ── Delegated behaviours that belong to the PAGE, not the module ──

            // The language select in the header submits on change. It is a
            // navigation, so it shows its loading state the moment it fires:
            // the select is disabled and the spinner beside it turns. Disabled
            // AFTER requestSubmit(), which builds the request synchronously, so
            // the chosen value still travels. Delegated from `document` because
            // the header is outside this page's root.
            document.addEventListener('change', function (e) {
                var select = e.target.closest('[data-menu-locale-select]');

                if (!select) {
                    return;
                }

                var form = select.form;

                form.classList.add('is-loading');

                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }

                select.disabled = true;
            });

            // Back/forward restores the page as it was left — select disabled,
            // spinner turning — with nothing in flight. Undo both.
            window.addEventListener('pageshow', function () {
                document.querySelectorAll('[data-menu-locale-form]').forEach(function (form) {
                    form.classList.remove('is-loading');
                    form.querySelector('[data-menu-locale-select]').disabled = false;
                });
            });

            // Delegated from `document`, not from the tree root: the side panel
            // renders into #mc-sp-body, which the host appends to <body> —
            // OUTSIDE this page's root. A listener on the root would silently
            // skip every control inside an open panel.

            // Edit / Item settings open in the side panel. The links are real
            // hrefs, so this is an upgrade, not a requirement: preventDefault()
            // also suppresses the global button spinner, which is correct
            // because no navigation happens.
            document.addEventListener('click', function (e) {
                var trigger = e.target.closest('[data-menu-panel]');

                if (!trigger || !window.McSidePanel) {
                    return;
                }

                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                    return;   // let the browser open it in a new tab
                }

                e.preventDefault();

                McSidePanel.open({
                    title: trigger.getAttribute('data-menu-panel-title') || '',
                    subtitle: trigger.getAttribute('data-menu-panel-subtitle') || '',
                    icon: 'menu',
                    iconColor: 'teal',
                    size: 'lg',
                    url: trigger.getAttribute('href'),
                });
            });

            // Destructive posts confirm first when a dialog is available.
            // Without JS the form simply submits — an admin-only, reversible
            // action (the customisation is deleted, the declared node is not),
            // so a missing confirmation is a downgrade, never a hazard.
            document.addEventListener('submit', function (e) {
                var form = e.target;

                if (!(form instanceof HTMLFormElement)) {
                    return;
                }

                var message = form.getAttribute('data-menu-confirm');

                if (!message || form.dataset.menuConfirmed === '1' || !window.McDialog) {
                    return;
                }

                e.preventDefault();

                McDialog.confirm({
                    title: root.getAttribute('data-menu-confirm-title'),
                    message: message,
                    type: 'danger',
                    confirmText: root.getAttribute('data-menu-confirm-ok'),
                    cancelText: root.getAttribute('data-menu-confirm-cancel'),
                    onConfirm: function () {
                        form.dataset.menuConfirmed = '1';
                        // requestSubmit() so the submit event fires again and the
                        // global spinner handler sees it; the guard above lets it
                        // through the second time.
                        if (typeof form.requestSubmit === 'function') {
                            form.requestSubmit();
                        } else {
                            form.submit();
                        }
                    },
                });
            });

            // The side panel loads its form over AJAX, so components inside it
            // are initialised when the body changes rather than on page load.
            var panelBody = document.getElementById('mc-sp-body');

            if (panelBody && window.MutationObserver) {
                new MutationObserver(function () {
                    McMenuManager.mountForm(panelBody);
                }).observe(panelBody, { childList: true });
            }

            // A form rendered as a full page (the no-JS path, reached with JS
            // on by opening the link in a new tab) needs the same wiring.
            var standaloneForm = document.querySelector('[data-menu-form]');

            if (standaloneForm) {
                McMenuManager.mountForm(standaloneForm.parentNode);
            }
        })();
    </script>
@endsection
