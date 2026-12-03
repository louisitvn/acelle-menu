{{--
    Menu Manager — "Needs attention".

    PURE HTML. No <script> tag — the delete confirmation is delegated from
    `[data-menu-manager]` in manager/index.blade.php.

    INPUT (contract block: manager/index.blade.php):
      $view  \Acelle\Menu\Dto\ManagerView

    THREE SOURCES, one panel, because to an admin they are one question —
    "what no longer lines up?":
      1. $view->attention  list<AttentionRow>: a stored customisation whose node
                           is gone, a custom entry whose anchor is gone, and a
                           customisation still spelled with a key the platform
                           has since renamed.
      2. $view->faults     Collection<NavFault>: the platform's own durable
                           record, including faults other contributors caused —
                           the kinds an admin can act on. The legacy-layout
                           fault (NavFaultKind::isOperatorActionable() false) is
                           developer work: core records and logs it, this panel
                           does not list it.
      3. the re-check button, which re-runs the platform's integrity command.

    Nothing here auto-heals and nothing is hidden when it is inconvenient. Each
    row states what broke, since when, who reported it, and offers the two
    honest choices: point the customisation at something real, or delete it.
--}}

<div class="mc-card" id="mn-attention">
    <div class="mc-card-header">
        <h3 class="mc-card-title">
            @include('refactor.components.icons.mc-icon', ['icon' => 'alert-circle', 'size' => 18])
            {{ trans('menu::messages.attention.title') }}
            @if ($view->openFaultCount > 0)
                <span class="mc-badge mc-badge-red mc-badge-sm">{{ $view->openFaultCount }}</span>
            @endif
        </h3>

        <div class="mc-card-header-actions">
            <form method="POST" action="{{ route('plugin.acelle.menu.faults.recheck') }}">
                @csrf
                {{-- Both travel back: the surface says which tree to return to
                     (these two routes carry no {surface} segment of their own),
                     the locale says which language it was being read in. --}}
                <input type="hidden" name="surface" value="{{ $view->surface->value }}">
                <input type="hidden" name="locale" value="{{ $view->locale }}">
                <button type="submit" class="mc-btn mc-btn-secondary mc-btn-sm">
                    @include('refactor.components.icons.mc-icon', ['icon' => 'refresh', 'size' => 14])
                    {{ trans('menu::messages.action.recheck') }}
                </button>
            </form>
        </div>
    </div>

    <div class="mc-card-body">
        @unless ($view->hasAttention())
            <div class="mc-empty-inline">
                <span class="mc-empty-inline-icon">
                    @include('refactor.components.icons.mc-icon', ['icon' => 'check-circle', 'size' => 18])
                </span>
                <span class="mc-empty-inline-text">{{ trans('menu::messages.attention.none') }}</span>
            </div>
        @endunless

        {{-- ── 1. Stored rows that no longer line up ───────────────────────── --}}
        @foreach ($view->attention as $row)
            @php
                /**
                 * The sentence and the severity both come from the enum, which
                 * is total by construction — AttentionKind::messageKey() and
                 * ::isError() are match()es with no default arm, so a kind added
                 * later fails there rather than rendering here as one of these
                 * three and looking handled.
                 *
                 * The placeholders are passed together: a key that names no
                 * anchor passes null for :anchor and simply never uses it.
                 */
                $sentence = trans($row->kind->messageKey(), [
                    'key'     => $row->key,
                    'anchor'  => $row->anchorKey,
                    'current' => $row->currentKey,
                    'reason'  => $row->reason,
                ]);

                $isError = $row->kind->isError();
            @endphp

            <div class="mn-attention-item">
                <span class="mn-attention-icon {{ $isError ? 'is-error' : 'is-warning' }}">
                    @include('refactor.components.icons.mc-icon', [
                        'icon' => $isError ? 'error' : 'warning',
                        'size' => 18,
                    ])
                </span>

                <div class="mn-attention-body">
                    <div class="mn-attention-text">{{ $sentence }}</div>

                    <div class="mn-attention-meta">
                        <span class="mc-badge {{ $isError ? 'mc-badge-red' : 'mc-badge-orange' }} mc-badge-sm">
                            {{ $isError
                                ? trans('menu::messages.fault.severity_error')
                                : trans('menu::messages.fault.severity_warning') }}
                        </span>

                        <span class="mn-key">{{ $row->key }}</span>

                        @if ($row->isGroup)
                            <span class="mc-badge mc-badge-default mc-badge-sm">{{ trans('menu::messages.tree.group') }}</span>
                        @endif

                        {{-- A null date is a real state, not a gap: the Manager
                             spots the breakage from the catalog without waiting
                             for a customer page to render, so there is genuinely
                             no "first seen" yet. Saying nothing beats inventing
                             a timestamp. --}}
                        @if ($row->since !== null)
                            <span>{{ trans('menu::messages.attention.since', ['date' => $row->since->format('Y-m-d H:i')]) }}</span>
                        @else
                            <span>{{ trans('menu::messages.attention.not_yet_rendered') }}</span>
                        @endif
                    </div>

                    <div class="mn-attention-actions">
                        @switch ($row->kind)

                            @case (\Acelle\Menu\Dto\AttentionKind::OrphanOverride)
                                {{-- Point the stored customisation at a key the
                                     menu actually declares today. --}}
                                <form method="POST" action="{{ route('plugin.acelle.menu.node.migrate', ['surface' => $view->surface->value]) }}">
                                    @csrf
                                    <input type="hidden" name="locale" value="{{ $view->locale }}">
                                    <input type="hidden" name="from" value="{{ $row->key }}">

                                    <label class="mc-form-label mc-form-label-sm" for="mn-migrate-{{ md5($row->key) }}">
                                        {{ trans('menu::messages.action.migrate') }}
                                    </label>

                                    <select id="mn-migrate-{{ md5($row->key) }}" name="to" class="mc-form-select mc-select-inline" required>
                                        <option value="">{{ trans('menu::messages.attention.migrate_placeholder') }}</option>
                                        @foreach ($view->liveKeys as $liveKey)
                                            <option value="{{ $liveKey }}">{{ $liveKey }}</option>
                                        @endforeach
                                    </select>

                                    <button type="submit" class="mc-btn mc-btn-primary mc-btn-sm">
                                        {{ trans('menu::messages.action.migrate_apply') }}
                                    </button>
                                </form>

                                <form method="POST"
                                      action="{{ route('plugin.acelle.menu.node.reset', ['surface' => $view->surface->value]) }}"
                                      data-menu-confirm="{{ trans('menu::messages.confirm.delete_override') }}">
                                    @csrf
                                    <input type="hidden" name="locale" value="{{ $view->locale }}">
                                    <input type="hidden" name="key" value="{{ $row->key }}">
                                    <button type="submit" class="mc-btn mc-btn-danger-ghost mc-btn-sm">
                                        {{ trans('menu::messages.action.delete') }}
                                    </button>
                                </form>
                                @break

                            @case (\Acelle\Menu\Dto\AttentionKind::OrphanAnchor)
                                {{-- The entry still exists; only the thing it
                                     was pinned to is gone. Editing it is how a
                                     new position gets chosen. --}}
                                <a href="{{ route('plugin.acelle.menu.custom.edit', ['item' => $row->customItemId]) }}"
                                   class="mc-btn mc-btn-primary mc-btn-sm"
                                   data-menu-panel
                                   data-menu-panel-title="{{ trans('menu::messages.action.custom_settings') }}"
                                   data-menu-panel-subtitle="{{ $row->key }}">
                                    {{ trans('menu::messages.action.choose_position') }}
                                </a>

                                <form method="POST"
                                      action="{{ route('plugin.acelle.menu.custom.destroy', ['item' => $row->customItemId]) }}"
                                      data-menu-confirm="{{ trans('menu::messages.confirm.delete_custom') }}">
                                    @csrf
                                    <button type="submit" class="mc-btn mc-btn-danger-ghost mc-btn-sm">
                                        {{ trans('menu::messages.action.delete') }}
                                    </button>
                                </form>
                                @break

                            @case (\Acelle\Menu\Dto\AttentionKind::CorruptOverride)
                                {{-- The ENTRY is fine; the stored customisation
                                     is not, and the platform refuses it on every
                                     render. Two honest actions, the same two the
                                     edit form offers: open it and set it again,
                                     or throw the customisation away. Until this
                                     case existed the only button on such a row
                                     was the platform's "Mark resolved", which
                                     the very next render undid. --}}
                                <a href="{{ route('plugin.acelle.menu.node.edit', ['surface' => $view->surface->value, 'key' => $row->key, 'locale' => $view->locale]) }}"
                                   class="mc-btn mc-btn-secondary mc-btn-sm"
                                   data-menu-panel
                                   data-menu-panel-title="{{ trans('menu::messages.action.edit') }}"
                                   data-menu-panel-subtitle="{{ $row->key }}">
                                    {{ trans('menu::messages.action.edit') }}
                                </a>

                                <form method="POST"
                                      action="{{ route('plugin.acelle.menu.node.reset', ['surface' => $view->surface->value]) }}"
                                      data-menu-confirm="{{ trans('menu::messages.confirm.reset') }}">
                                    @csrf
                                    <input type="hidden" name="locale" value="{{ $view->locale }}">
                                    <input type="hidden" name="key" value="{{ $row->key }}">
                                    <button type="submit" class="mc-btn mc-btn-danger-ghost mc-btn-sm">
                                        {{ trans('menu::messages.action.reset') }}
                                    </button>
                                </form>
                                @break

                            @case (\Acelle\Menu\Dto\AttentionKind::DeprecatedKey)
                                <form method="POST" action="{{ route('plugin.acelle.menu.node.migrate', ['surface' => $view->surface->value]) }}">
                                    @csrf
                                    <input type="hidden" name="locale" value="{{ $view->locale }}">
                                    <input type="hidden" name="from" value="{{ $row->key }}">
                                    <input type="hidden" name="to" value="{{ $row->currentKey }}">
                                    <button type="submit" class="mc-btn mc-btn-secondary mc-btn-sm">
                                        {{ trans('menu::messages.action.rewrite_key', ['key' => $row->currentKey]) }}
                                    </button>
                                </form>
                                @break

                            @default
                                {{-- No silent default. AttentionKind is closed and
                                     every case above is handled; reaching here
                                     means a case was added without giving it an
                                     action, and rendering the row with no way to
                                     act on it is exactly the "broken looks
                                     normal" failure this panel exists to prevent. --}}
                                @php
                                    throw new \LogicException(
                                        'Unhandled AttentionKind in the Menu Manager panel: ' . $row->kind->value
                                    );
                                @endphp
                        @endswitch
                    </div>
                </div>
            </div>
        @endforeach

        {{-- ── 2. The platform's durable fault rows ────────────────────────── --}}
        @foreach ($view->faults as $fault)
            @php
                /**
                 * Severity is derived by the platform from the fault kind — two
                 * cases, matched exhaustively so a third severity added upstream
                 * stops here instead of quietly rendering as a warning.
                 */
                $severity = $fault->severity();

                $severityLabel = match ($severity) {
                    \App\Services\Nav\NavFaultSeverity::ERROR   => trans('menu::messages.fault.severity_error'),
                    \App\Services\Nav\NavFaultSeverity::WARNING => trans('menu::messages.fault.severity_warning'),
                };

                $severityClass = match ($severity) {
                    \App\Services\Nav\NavFaultSeverity::ERROR   => 'is-error',
                    \App\Services\Nav\NavFaultSeverity::WARNING => 'is-warning',
                };

                $severityBadge = match ($severity) {
                    \App\Services\Nav\NavFaultSeverity::ERROR   => 'mc-badge-red',
                    \App\Services\Nav\NavFaultSeverity::WARNING => 'mc-badge-orange',
                };

                $severityIcon = match ($severity) {
                    \App\Services\Nav\NavFaultSeverity::ERROR   => 'error',
                    \App\Services\Nav\NavFaultSeverity::WARNING => 'warning',
                };
            @endphp

            <div class="mn-attention-item">
                <span class="mn-attention-icon {{ $severityClass }}">
                    @include('refactor.components.icons.mc-icon', ['icon' => $severityIcon, 'size' => 18])
                </span>

                <div class="mn-attention-body">
                    <div class="mn-attention-text">
                        <strong>{{ trans($fault->kindEnum()->labelKey()) }}</strong>
                        — {{ $fault->message }}
                    </div>

                    <div class="mn-attention-meta">
                        <span class="mc-badge {{ $severityBadge }} mc-badge-sm">{{ $severityLabel }}</span>
                        <span class="mn-key">{{ $fault->anchor_key }}</span>
                        <span>{{ trans('menu::messages.attention.source', ['source' => $fault->source]) }}</span>
                        <span>{{ trans('menu::messages.attention.hits', ['count' => $fault->hits]) }}</span>
                        @if ($fault->first_seen_at !== null)
                            <span>{{ trans('menu::messages.attention.since', ['date' => $fault->first_seen_at->format('Y-m-d H:i')]) }}</span>
                        @endif
                    </div>

                    <div class="mn-attention-actions">
                        {{-- The full 64-character identity hash, never a prefix.
                             NavFaults::resolveIdentity() refuses a prefix itself
                             now, so this is belt and braces; its predecessor
                             resolveByOperator() PREFIX-MATCHED, and a shortened
                             hash from here could close rows the admin never
                             clicked. --}}
                        <form method="POST"
                              action="{{ route('plugin.acelle.menu.faults.resolve', ['hash' => $fault->identity_hash]) }}"
                              data-menu-confirm="{{ trans('menu::messages.confirm.resolve_fault') }}">
                            @csrf
                            <input type="hidden" name="surface" value="{{ $view->surface->value }}">
                            <input type="hidden" name="locale" value="{{ $view->locale }}">
                            <button type="submit" class="mc-btn mc-btn-secondary mc-btn-sm">
                                {{ trans('menu::messages.action.mark_resolved') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
