@extends('refactor.layouts.admin')

{{--
    Menu Manager — create or edit an admin-owned node, as a FULL PAGE.

    Routes: plugin.acelle.menu.custom.create (GET) and
            plugin.acelle.menu.custom.edit   (GET)

    One page for both, because manager/custom/_form.blade.php already decides
    everything from `$item === null`. Two near-identical pages would be two
    places for the same field list to drift.

    The controller returns the bare partial for an XHR request (the side panel)
    and this page for a normal one, so "New item", "New group" and
    "Item settings" are real links with a real destination.

    INPUT: everything manager/custom/_form.blade.php needs, plus
      $assetVersion  string
--}}

@section('title', $item === null
    ? trans('menu::messages.page.create_title')
    : trans('menu::messages.page.edit_custom_title'))

@section('head')
    <link rel="stylesheet" href="{{ route('plugin.acelle.menu.asset.css') }}?v={{ $assetVersion }}">
@endsection

@section('page-header')
    <div class="mc-page-header">
        <div>
            <p class="mc-section-desc" style="margin-bottom:var(--space-1);">
                <a href="{{ route('plugin.acelle.menu.surface', ['surface' => $surface->value]) }}"
                   class="mc-btn mc-btn-link mc-btn-sm" style="padding:0;">
                    {{ trans('menu::messages.page.title') }}
                </a>
            </p>

            <h1 class="mc-page-title">
                @if ($item === null)
                    {{ $isGroup
                        ? trans('menu::messages.action.new_group')
                        : trans('menu::messages.action.new_item') }}
                @else
                    {{ trans('menu::messages.page.edit_custom_title') }}
                @endif
            </h1>

            <p class="mc-page-subtitle">
                {{ $isGroup
                    ? trans('menu::messages.page.create_group_subtitle')
                    : trans('menu::messages.page.create_item_subtitle') }}
            </p>
        </div>
    </div>
@endsection

@section('content')
<div data-menu-manager
     data-menu-surface="{{ $surface->value }}"
     data-menu-confirm-title="{{ trans('menu::messages.confirm.title') }}"
     data-menu-confirm-ok="{{ trans('menu::messages.confirm.ok') }}"
     data-menu-confirm-cancel="{{ trans('menu::messages.confirm.cancel') }}">

    {{-- An admin-created entry always renders. Saying so up front stops the
         obvious wrong assumption — that adding an item here somehow grants or
         restricts access to whatever it points at. --}}
    <div class="mc-alert mc-alert-teal" style="margin-bottom:var(--space-5);">
        <div class="mc-alert-icon">
            @include('refactor.components.icons.mc-icon', ['icon' => 'info', 'size' => 18])
        </div>
        <div class="mc-alert-content">
            <div class="mc-alert-title">{{ trans('menu::messages.doctrine.custom_always_visible_title') }}</div>
            <div class="mc-alert-text">{{ trans('menu::messages.doctrine.custom_always_visible') }}</div>
        </div>
    </div>

    <div class="mc-card" style="max-width:44rem;">
        @include('menu::manager.custom._form')
    </div>
</div>
@endsection

@section('scripts')
    @include('menu::manager._form_scripts')
@endsection
