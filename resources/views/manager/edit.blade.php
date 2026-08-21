@extends('refactor.layouts.admin')

{{--
    Menu Manager — edit one declared node, as a FULL PAGE.

    Route: plugin.acelle.menu.node.edit  (GET)

    This is not a duplicate of the side panel; it is the same partial in its
    other home. The controller returns the bare partial for an XHR request (the
    panel) and this page for a normal one — so "Edit" is a real link that works
    with JavaScript off, in a new tab, and when a validation redirect lands the
    admin back on it. Nothing about the form differs between the two.

    INPUT: everything manager/_node_form.blade.php needs, plus
      $assetVersion  string
--}}

@section('title', trans('menu::messages.page.edit_title'))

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
            {{-- A null label is the declared state of the two heading-less
                 groups; an ITEM always previews to something. --}}
            <h1 class="mc-page-title">{{ $row->effectiveLabel ?? trans('menu::messages.tree.group_unnamed') }}</h1>
            <p class="mc-page-subtitle">{{ trans('menu::messages.page.edit_subtitle') }}</p>
        </div>
    </div>
@endsection

@section('content')
<div data-menu-manager
     data-menu-surface="{{ $surface->value }}"
     data-menu-confirm-title="{{ trans('menu::messages.confirm.title') }}"
     data-menu-confirm-ok="{{ trans('menu::messages.confirm.ok') }}"
     data-menu-confirm-cancel="{{ trans('menu::messages.confirm.cancel') }}">

    {{-- Same doctrine line as the tree page. It is repeated rather than linked
         because this is the screen where the Hidden switch actually is. --}}
    <div class="mc-alert mc-alert-info" style="margin-bottom:var(--space-5);">
        <div class="mc-alert-icon">
            @include('refactor.components.icons.mc-icon', ['icon' => 'info', 'size' => 18])
        </div>
        <div class="mc-alert-content">
            <div class="mc-alert-title">{{ trans('menu::messages.doctrine.title') }}</div>
            <div class="mc-alert-text">{{ trans('menu::messages.doctrine.presentation_not_auth') }}</div>
        </div>
    </div>

    <div class="mc-card" style="max-width:44rem;">
        @include('menu::manager._node_form')
    </div>
</div>
@endsection

@section('scripts')
    @include('menu::manager._form_scripts')
@endsection
