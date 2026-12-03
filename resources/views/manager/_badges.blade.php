{{--
    The state badge cluster for one node. Shared by group headers and item rows
    so the two can never drift apart.

    PURE HTML, no <script> — same reason as _tree.blade.php.

    INPUT:
      $row  \Acelle\Menu\Dto\ManagerRow

    Ordering is deliberate: WHERE it came from first (it never changes), then
    what the admin did to it (hidden / renamed / moved), then the one condition
    that needs action (a key the menu has renamed underneath the override).
--}}

@php
    /**
     * Source is a total three-way split — 'core', this plugin's own slug, or
     * some other contributor's slug. There is no fourth case and no default
     * arm: an unstamped node is already normalised to 'core' by
     * NavCatalog::sourceOf() before it reaches here.
     */
    $sourceIsCore   = $row->source === 'core';
    $sourceIsCustom = $row->isCustom;
@endphp

{{-- One tinted colour per source, so the eye finds the origin before reading
     it: built in orange, added by you teal, from a plugin purple
     (menu-manager.css, .mn-badge-tint). --}}
@if ($sourceIsCore)
    <span class="mc-badge mc-badge-sm mn-badge-tint mn-tone-orange">{{ trans('menu::messages.tree.source_core') }}</span>
@elseif ($sourceIsCustom)
    <span class="mc-badge mc-badge-sm mn-badge-tint mn-tone-teal">{{ trans('menu::messages.tree.source_custom') }}</span>
@else
    <span class="mc-badge mc-badge-sm mn-badge-tint mn-tone-purple">
        {{ trans('menu::messages.tree.source_plugin', ['slug' => $row->source]) }}
    </span>
@endif

{{-- Two different hides, two different badges — but BOTH are now reversible
     from this screen, and the second one NAMES the contributor.

     hiddenByAdmin()   the admin's own stored hide. Grey, edited here.
     hiddenByOthers()  every OTHER contributor that tombstoned this node, read
                       straight off CatalogRow.hidden_by. Amber, and the chip
                       design §8.4 point 6 asked for: it says who, and the edit
                       form offers "always shown" to overrule them, because the
                       Menu Manager runs last. Before core's hide() tombstoned,
                       neither half of that was possible and this badge could
                       only state a fact the admin could do nothing about. --}}
@if ($row->hiddenByAdmin())
    <span class="mc-badge mc-badge-outline mc-badge-sm">
        @include('refactor.components.icons.mc-icon', ['icon' => 'eye-off', 'size' => 12])
        {{ trans('menu::messages.tree.hidden') }}
    </span>
@endif

@foreach ($row->hiddenByOthers() as $hider)
    <span class="mc-badge mc-badge-orange mc-badge-sm">
        @include('refactor.components.icons.mc-icon', ['icon' => 'eye-off', 'size' => 12])
        {{ trans('menu::messages.tree.hidden_by', ['who' => $hider]) }}
    </span>
@endforeach

{{-- INHERITED, and muted because there is nothing to do to THIS row: the item
     is not hidden, its section is, and NavRenderer drops a tombstoned group
     before it looks at a single item inside it. Without this chip the row read
     "Always visible" while the customer saw nothing — the anomaly that looks
     like a normal state. Un-hiding this item would not bring the section back,
     which is exactly why it is not folded into the badges above and why
     unhideable() stays keyed to the row's OWN hiddenBy. --}}
@if ($row->inHiddenSection)
    <span class="mc-badge mc-badge-default mc-badge-sm">
        @include('refactor.components.icons.mc-icon', ['icon' => 'eye-off', 'size' => 12])
        {{ trans('menu::messages.tree.in_hidden_section') }}
    </span>
@endif

{{-- "There is a wording customisation on this entry" — in SOME language or in
     every one of them. Deliberately not per-language: an admin who renamed only
     German must still be able to find that row while reading the tree in
     English, and this chip is what points them at it.

     Whether the wording actually CHANGES in the language on screen is a
     different question, answered by ManagerRow::rewordedHere(), which is what
     gates the "Originally: …" line in _tree.blade.php. The two disagree exactly
     when they should: renamed-in-German-only, read in English. --}}
@if ($row->renamed)
    <span class="mc-badge mc-badge-outline mc-badge-sm">{{ trans('menu::messages.tree.renamed') }}</span>
@endif

@if ($row->moved)
    <span class="mc-badge mc-badge-outline mc-badge-sm">{{ trans('menu::messages.tree.moved') }}</span>
@endif

@if ($row->deprecatedKey)
    {{-- Amber, not red: the customisation still WORKS — core resolved the alias
         for it. The action is "rewrite it before the next major", which the
         Needs-attention panel spells out in full. --}}
    <span class="mc-badge mc-badge-orange mc-badge-sm">{{ trans('menu::messages.tree.deprecated_key') }}</span>
@endif
