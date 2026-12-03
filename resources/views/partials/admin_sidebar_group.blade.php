{{--
    Admin sidebar group — returned as raw HTML from the `admin.sidebar.groups`
    hook in ServiceProvider::boot(). The host echoes the string between its own
    groups.

    Primitives copied from acelle/messenger's and acelle/ai's partial, which are
    the two shipped precedents:
        <div class="mc-nav-group" data-mc-nav-group="<slug>">
            <div class="mc-nav-group-label">label</div>
            <a class="mc-nav-item {{ active }}">
                <span class="mc-nav-item-icon">@include mc-icon</span>
                <span class="mc-nav-item-label">label</span>
            </a>
        </div>

    Never an <h3> for the group title and never a raw material-symbols ligature
    for a primary icon (DISCOVERIES §L9). `menu` and `warning` are both real
    @case arms in mc-icon.blade.php.

    INPUT: none — this partial reads what it needs, because a Hook callback has
    no view data to be handed.

    THE FAULT COUNT is site-wide, and counts what an admin can act on.
    NavFaults::openOperatorActionableCount() counts every open actionable fault
    on every surface, not this plugin's own; the badge is the operator's
    standing signal that the menu contract is breached somewhere, and hiding it
    because "we did not cause it" is exactly how a fault table nobody looks at
    accumulates. The one kind left out (the legacy layout, see
    NavFaultKind::isOperatorActionable()) is the same failure from the other
    side: a red count no admin can ever clear teaches them to ignore the badge.

    ADMIN ONLY. This group appears in the admin sidebar and links to admin
    routes; it never links into customer space, and nothing in customer space
    links here.
--}}

@php
    $openFaults = \App\Services\Nav\NavFaults::openOperatorActionableCount();

    /** W1 declares one surface; cases() keeps this correct when core adds more. */
    $defaultSurface = \App\Services\Nav\NavSurface::cases()[0];

    $isActive = request()->is('plugins/acelle/menu*');
@endphp

<div class="mc-nav-group" data-mc-nav-group="menu-manager">
    <div class="mc-nav-group-label">
        <span>{{ trans('menu::messages.sidebar.group') }}</span>
    </div>

    <a href="{{ route('plugin.acelle.menu.surface', ['surface' => $defaultSurface->value]) }}"
       class="mc-nav-item {{ $isActive ? 'active' : '' }}">
        <span class="mc-nav-item-icon">
            @include('refactor.components.icons.mc-icon', ['icon' => 'menu', 'size' => 20])
        </span>
        <span class="mc-nav-item-label">{{ trans('menu::messages.sidebar.manager') }}</span>
    </a>

    <a href="{{ route('plugin.acelle.menu.surface', ['surface' => $defaultSurface->value]) }}#mn-attention"
       class="mc-nav-item">
        <span class="mc-nav-item-icon">
            @include('refactor.components.icons.mc-icon', ['icon' => 'warning', 'size' => 20])
        </span>
        <span class="mc-nav-item-label">{{ trans('menu::messages.sidebar.faults') }}</span>

        @if ($openFaults > 0)
            <span class="mc-badge mc-badge-red mc-badge-sm">{{ $openFaults }}</span>
        @endif
    </a>
</div>
