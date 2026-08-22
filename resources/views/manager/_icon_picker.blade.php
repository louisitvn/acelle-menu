{{--
    Icon field — a preview, a text box, and a grid you can actually pick from.

    It was a bare text input with a <datalist>. A datalist is invisible until you
    type, offers no picture, and an admin who does not already know that "dns" is
    the icon for sending servers has no way to find that out. Naming a thing you
    cannot see is not a choice.

    THREE PARTS, and the text box is deliberately still one of them:

      · PREVIEW — renders the icon the box currently names, so the answer to
        "what will this look like" is on screen instead of two navigations away.
      · TEXT BOX — kept, because NavIcons::assertRenderable() accepts an mc-icon
        name OR any Material Symbols ligature, and the ligature set is thousands
        of names this plugin has no list of. Removing the box would narrow what
        the server accepts, which is a worse trade than a slightly busier field.
      · GRID — every mc-icon name the application ships, drawn, filterable, and
        clickable. This is the part that turns the field into a choice.

    The grid is server-rendered inside a native <details>: it works with
    JavaScript off (open it, read the names, type one), and McMenuManager wires
    click-to-select, the filter and the live preview when JS is on.

    INPUT:
      $id           string   input id, unique on the page
      $name         string   posted field name
      $value        string   current value ('' = none)
      $placeholder  ?string  the declared icon a blank box inherits, or null
      $required     bool
--}}

@php
    /** Every name the host can draw. The single source — no copy lives here. */
    $iconNames = \App\Services\Nav\NavIcons::MC_ICON_NAMES;

    /**
     * What the preview draws right now. The typed value wins; failing that the
     * placeholder is what the entry actually renders with today. Null only for a
     * node that declares no icon at all, and then the preview stays empty rather
     * than inventing one.
     */
    $previewIcon = $value !== '' ? $value : ($placeholder ?? '');

    /** A name the grid does not carry is a Material ligature — drawn as one. */
    $previewIsMc = $previewIcon !== '' && in_array($previewIcon, $iconNames, true);
@endphp

<div class="mn-icon-field" data-menu-icon-field>

    <div class="mn-icon-field-row">
        {{-- aria-hidden: the value is already announced by the input beside it,
             so a screen reader reading the same thing twice would be noise. --}}
        <span class="mn-icon-preview" data-menu-icon-preview aria-hidden="true">
            @if ($previewIsMc)
                @include('refactor.components.icons.mc-icon', ['icon' => $previewIcon, 'size' => 22])
            @elseif ($previewIcon !== '')
                <span class="material-symbols-rounded">{{ $previewIcon }}</span>
            @endif
        </span>

        <input type="text"
               class="mc-form-input mn-icon-input"
               id="{{ $id }}"
               name="{{ $name }}"
               data-menu-icon-input
               list="{{ $id }}-names"
               autocomplete="off"
               maxlength="64"
               @if ($required) required @endif
               value="{{ $value }}"
               @if ($placeholder !== null) placeholder="{{ $placeholder }}" @endif>
    </div>

    {{-- Kept alongside the grid: typing remains the fast path for someone who
         knows the name, and it is the only path for a Material ligature. --}}
    <datalist id="{{ $id }}-names">
        @foreach ($iconNames as $iconName)
            <option value="{{ $iconName }}"></option>
        @endforeach
    </datalist>

    <details class="mc-explainer mc-explainer-sm mn-icon-browser" data-menu-icon-browser>
        <summary>{{ trans('menu::messages.form.icon_browse') }}</summary>

        <div class="mc-explainer-body">
            <input type="search"
                   class="mc-form-input mn-icon-search"
                   data-menu-icon-search
                   autocomplete="off"
                   placeholder="{{ trans('menu::messages.form.icon_search') }}"
                   aria-label="{{ trans('menu::messages.form.icon_search') }}">

            {{-- type="button": inside a form, a bare <button> submits, and a grid
                 of 130 accidental submit buttons is its own kind of bug. --}}
            <div class="mn-icon-grid" data-menu-icon-grid role="group"
                 aria-label="{{ trans('menu::messages.form.icon_browse') }}">
                @foreach ($iconNames as $iconName)
                    <button type="button"
                            class="mn-icon-tile {{ $value === $iconName ? 'is-selected' : '' }}"
                            data-menu-icon-option="{{ $iconName }}"
                            title="{{ $iconName }}"
                            aria-label="{{ $iconName }}">
                        @include('refactor.components.icons.mc-icon', ['icon' => $iconName, 'size' => 22])
                        <span class="mn-icon-tile-name">{{ $iconName }}</span>
                    </button>
                @endforeach
            </div>

            <p class="mn-icon-empty" data-menu-icon-empty hidden>
                {{ trans('menu::messages.form.icon_no_match') }}
            </p>
        </div>
    </details>
</div>
