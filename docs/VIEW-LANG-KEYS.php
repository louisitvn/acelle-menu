<?php

/*
|------------------------------------------------------------------------------
| Every `menu::messages.*` key the VIEWS reference — handoff, not the real file.
|------------------------------------------------------------------------------
|
| resources/lang/en/messages.php is the lang builder's file, so this is NOT it.
| It is the exact, complete key set that resources/views/** resolves, with
| English copy, ready to merge. Without these keys every screen renders raw
| dotted keys.
|
| RULES THIS FILE ALREADY OBEYS — keep them when merging:
|   · FLAT dotted keys. Not one value is an array.
|   · The word "Acelle" appears in no value. Product-neutral wording throughout
|     ("the platform", "the application", "the menu").
|   · BUILD-SPEC §9 keys keep their spec wording verbatim where they exist.
|
| DELTAS FROM BUILD-SPEC §9, and why — all four are deliberate:
|
|   1. `tree.highlights_on` ("Highlights on: :patterns") is REPLACED by
|      `tree.highlights_on_label` + `tree.highlights_none`. The view renders
|      each pattern as its own <code> chip so a long list wraps and each
|      pattern is separately selectable; a single interpolated string cannot do
|      that. Same sentence, split at the colon.
|
|   2. `tree.hidden_by_plugin` ("Hidden by :slug — you have overridden this")
|      is REPLACED by `tree.removed_by_addon` + `form.hidden_locked`. Design
|      §8.4 point 6 assumes two things the current core API cannot give:
|      WHICH contributor hid the node, and an admin override that outranks it.
|      NavTree::hide() deletes rather than tombstones, so ManagerRow can carry
|      `hiddenByOther` as a boolean but can name nobody and reverse nothing
|      (CORE API GAPS #1). The replacement copy therefore states the fact and
|      does not promise the override. Restore the spec wording the day core
|      ships hide()/unhide() with a `hidden_by` stamp.
|
|   3. `surface.tab` is NOT USED. The tab is labelled from core's own
|      NavSurface::labelKey() ("Customer sidebar"), which is already
|      translated, already per-surface, and needs no edit when core adds the
|      three W3 surfaces.
|
|   4. `form.is_group` is NOT USED. Item-versus-section is decided before the
|      form opens (two separate buttons → `?is_group=`), so the form never
|      offers it as a field. A section and an item do not share a field list,
|      and a radio that silently rewrites half the form is worse than two
|      honest entry points.
|
|   5. `form.label` ("Label (:locale)"), `form.locale_default`,
|      `form.label_help` and `form.custom_label_help` are RETIRED, and
|      `error.default_label_required` with them. They belonged to a wording
|      section that rendered ONE BOX PER INSTALLED LANGUAGE — nineteen of them
|      on a fully translated install — with nothing that meant "all of them".
|      Which language an admin had renamed was therefore an accident of which
|      box they happened to fill; an automated test filled the alphabetically
|      first one (Czech), believed it had renamed the menu, and the English
|      sidebar was of course unchanged.
|
|      The replacement is ONE box that means every language
|      (`form.label_shared`, stored under the reserved `label_override` key '*')
|      plus a native <details> disclosure holding the per-language boxes
|      (`form.other_languages`). `error.shared_label_required` replaces
|      `error.default_label_required`: a node the admin invents needs a name
|      that applies everywhere, not a name in one nominated language.
|      `error.label_not_text` and `error.label_too_long` are new — they replace
|      Laravel's own "The labels.* field …", which names a field that appears on
|      no screen and whose '*' reads as a wildcard.
|
| DO NOT PRUNE `attention.orphan_override`, `attention.orphan_anchor` or
| `attention.deprecated_key` because a grep for `menu::messages.` in the views
| does not find them. They are resolved INDIRECTLY, through
| `AttentionKind::messageKey()`, which is exactly where that taxonomy belongs.
|
| `flash.*`, `error.core_active_readonly`, `error.group_cannot_move` and
| `error.empty_label_override` are NOT listed here: they are raised by the
| controller and the writer, not by a view. `error.prepend_group_unsupported`
| IS listed, because the form prints it next to the disabled option.
|
*/

return array (

    // ── Page chrome ──────────────────────────────────────────────────────────
    'page.title'                     => 'Menu Manager',
    'page.subtitle'                  => 'Reorder, rename, hide and extend the menus.',
    'page.edit_title'                => 'Edit menu entry',
    'page.edit_subtitle'             => 'Change how this entry appears. It stays exactly where the application declares it unless you say otherwise.',
    'page.create_title'              => 'New menu entry',
    'page.edit_custom_title'         => 'Menu entry settings',
    'page.create_item_subtitle'      => 'Add a link of your own to this menu.',
    'page.create_group_subtitle'     => 'Add a new section to this menu.',
    'page.language'                  => 'Language',

    // ── The doctrine, on screen ──────────────────────────────────────────────
    'doctrine.title'                 => 'Hiding is about appearance, not access',
    'doctrine.presentation_not_auth' => 'Hiding a menu item changes what people see, not what they may do. The page stays reachable by its URL, and permissions are unchanged. To take access away, change the plan or the permission.',
    'doctrine.plugin_hidden_not_listed' => 'An entry that an add-on removed is listed here and marked, but it cannot be restored from this page — the add-on has to stop removing it. Which add-on did it cannot be shown, because the platform does not record that yet.',
    'doctrine.custom_always_visible_title' => 'An entry you add is always shown',
    'doctrine.custom_always_visible' => 'Entries you create here carry no condition: everyone who sees this menu sees them. Whether they may open the page it points at is decided by permissions, exactly as before.',

    // ── The tree ─────────────────────────────────────────────────────────────
    'tree.empty'                     => 'This menu declares nothing yet.',
    'tree.empty_help'                => 'Once the application or an add-on declares an entry, it appears here and can be renamed, reordered or hidden.',
    'tree.group'                     => 'Section',
    'tree.group_unnamed'             => 'Unnamed section',
    'tree.group_empty'               => 'This section declares no entries.',
    'tree.group_gate'                => 'A section is shown whenever at least one entry inside it is shown.',
    'tree.hidden'                    => 'Hidden',
    'tree.renamed'                   => 'Renamed',
    'tree.moved'                     => 'Moved',
    'tree.deprecated_key'            => 'Old identifier',
    'tree.source_core'               => 'Built in',
    'tree.source_plugin'             => 'From :slug',
    'tree.source_custom'             => 'Added by you',
    'tree.removed_by_addon'          => 'Removed by an add-on',
    'tree.declared_label'            => 'Originally: :label',
    'tree.highlights_on_label'       => 'Highlights on:',
    'tree.highlights_none'           => 'no paths',
    'tree.active_readonly'           => 'Built-in entries highlight on paths the application controls.',
    'tree.order_hint'                => 'Use the arrows or drag an entry, then save.',
    'tree.order_unsaved'             => 'You have moved entries here and not saved yet.',
    'tree.group_order_hint'          => 'Use the arrows or drag a section, then save.',

    // ── Actions ──────────────────────────────────────────────────────────────
    'action.edit'                    => 'Edit',
    'action.custom_settings'         => 'Entry settings',
    'action.save'                    => 'Save',
    'action.create'                  => 'Create',
    'action.cancel'                  => 'Cancel',
    'action.reset'                   => 'Reset to default',
    'action.delete'                  => 'Delete',
    'action.save_order'              => 'Save order',
    'action.save_group_order'        => 'Save section order',
    'action.move_up'                 => 'Move up',
    'action.move_down'               => 'Move down',
    'action.new_item'                => 'New entry',
    'action.new_group'               => 'New section',
    'action.migrate'                 => 'Point it at',
    'action.migrate_apply'           => 'Move it',
    'action.rewrite_key'             => 'Rewrite to :key',
    'action.choose_position'         => 'Choose a new position',
    'action.recheck'                 => 'Re-check menu integrity',
    'action.mark_resolved'           => 'Mark resolved',
    'action.show_language'           => 'Show',

    // ── Needs attention ──────────────────────────────────────────────────────
    'attention.title'                => 'Needs attention',
    'attention.none'                 => 'Nothing needs attention.',
    'attention.orphan_override'      => 'You customised ":key", which the menu no longer declares. Point the customisation at the entry that replaced it, or delete it.',
    'attention.orphan_anchor'        => '":key" is attached to ":anchor", which the menu no longer declares. Choose a new position, or delete the entry.',
    'attention.deprecated_key'       => '":key" was renamed to ":current". Your customisation still works; rewrite it before the next major release.',
    'attention.corrupt_override'     => 'Your customisation of ":key" cannot be applied and is being ignored on every page: :reason Open it and set it again, or delete it.',
    'attention.migrate_placeholder'  => 'Choose an entry…',
    'attention.since'                => 'Since :date',
    'attention.not_yet_rendered'     => 'Found by this page; no menu has been drawn since',
    'attention.hits'                 => 'Seen :count times',
    'attention.source'               => 'Reported by :source',
    'fault.severity_error'           => 'Error',
    'fault.severity_warning'         => 'Warning',

    // ── Confirmations ────────────────────────────────────────────────────────
    'confirm.title'                  => 'Are you sure?',
    'confirm.ok'                     => 'Yes, continue',
    'confirm.cancel'                 => 'Cancel',
    'confirm.reset'                  => 'This removes your customisation. The entry goes back to exactly what the application declares.',
    'confirm.delete_override'        => 'This deletes the customisation. The entry it pointed at no longer exists, so nothing else changes.',
    'confirm.delete_custom'          => 'This deletes the entry you created. It disappears from the menu for everyone.',
    'confirm.resolve_fault'          => 'This marks the problem as handled. It comes back if the menu reports it again.',

    // ── Forms ────────────────────────────────────────────────────────────────
    'form.errors_title'              => 'This could not be saved',
    'form.section_identity'          => 'Identity',
    'form.section_visibility'        => 'Appearance in the menu',
    'form.section_wording'           => 'Wording',
    'form.section_appearance'        => 'Icon',
    'form.section_placement'         => 'Position',
    'form.section_link'              => 'Link',
    'form.section_highlighting'      => 'Highlighting',

    'form.hidden'                    => 'Hide from the menu',
    'form.hidden_help'               => 'Appearance only — see the note above. The page stays reachable by its address.',
    'form.hidden_locked'             => 'An add-on removed this entry from the menu. It cannot be put back from here, and the platform does not record which add-on did it. Your own setting is kept and takes effect again if the add-on stops removing it.',

    // ONE box on show, and it means every language. `form.label`,
    // `form.locale_default`, `form.label_help` and `form.custom_label_help` are
    // RETIRED with the form that needed them — see delta 5 in the header.
    'form.label_shared'              => 'Name (used in every language)',
    'form.label_shared_help'         => 'This name replaces the built-in one everywhere, in every language. Leave it blank to keep the built-in name.',
    'form.custom_label_shared_help'  => 'The name people see, in every language. You can give a language its own name below.',
    'form.other_languages'           => 'Other languages',
    'form.other_languages_help'      => 'Give a language a name of its own. Leave one blank and it uses the name above — or the built-in name, if you left that blank too. The grey text in each box is the name that language will get.',
    'form.other_languages_custom_help' => 'Give a language a name of its own. Leave one blank and it uses the name above. The grey text in each box is the name that language will get.',

    'form.icon'                      => 'Icon',
    'form.icon_help'                 => 'Pick one of the suggested names, or type any icon name the application can render.',

    'form.move_to_group'             => 'Move to section',
    'form.move_to_group_none'        => 'Leave it where it is declared',
    'form.move_to_group_help'        => 'Moving an entry into a section you have hidden hides it too — that is what moving it there asks for.',
    'form.move_to_group_fixed'       => 'A built-in entry cannot change section: the platform ties its identifier to the section it belongs to. Hide it here and add an entry of your own in the other section instead.',

    'form.slug'                      => 'Identifier',
    'form.slug_help'                 => 'Lowercase letters, digits and underscores. It never changes and nothing else may use it.',
    'form.slug_immutable'            => 'The identifier is fixed. Everything that points at this entry — its position, your customisations, an upgrade — points at this string.',

    'form.placement'                 => 'Where it goes',
    'form.placement_after'           => 'After',
    'form.placement_before'          => 'Before',
    'form.placement_append'          => 'At the end of',
    'form.placement_prepend'         => 'At the start of',
    'form.anchor'                    => 'Relative to',
    'form.anchor_surface_end'        => 'The end of the menu',
    'form.anchor_help'               => 'If this entry ever disappears, your entry is listed under "Needs attention" instead of moving somewhere unexpected.',

    'form.url_kind'                  => 'Link type',
    'form.url_internal'              => 'A page in this application',
    'form.url_internal_desc'         => 'An address inside this installation, starting with a slash.',
    'form.url_external'              => 'Another website',
    'form.url_external_desc'         => 'A full address on another site, starting with http:// or https://.',
    'form.url_value'                 => 'Address',
    'form.url_value_help_internal'   => 'For example /rui/campaigns',
    'form.url_value_help_external'   => 'For example https://example.com/help',
    'form.target_blank'              => 'Open in a new tab',

    'form.active_patterns'           => 'Highlight on these paths',
    'form.active_patterns_help'      => 'One path pattern per entry, for example rui/sending/blacklist*',
    'form.active_patterns_placeholder' => 'Type a path and press Enter',
    'form.active_patterns_external_help' => 'A link to another website never highlights, so this can be left empty for one.',

    'form.enabled'                   => 'Enabled',
    'form.enabled_help'              => 'Turning this off removes the entry from the menu without deleting what you configured.',

    'form.reset_help'                => 'Removes every change you made to this entry and restores what the application declares.',
    'form.delete_help'               => 'Deletes this entry permanently.',

    // ── Errors printed next to a control ─────────────────────────────────────
    'error.prepend_group_unsupported' => 'A new section can only be placed after, before, or at the end.',

    // ── Admin sidebar ────────────────────────────────────────────────────────
    'sidebar.group'                  => 'Menus',
    'sidebar.manager'                => 'Menu Manager',
    'sidebar.faults'                 => 'Menu faults',

    // Why a STORED customisation cannot be applied — the CorruptOverride panel row.
    'corrupt.label_map'              => 'the wording it stores is not a language-by-language list of text.',
    'corrupt.active_patterns'        => 'the highlight paths it stores are empty, or are not a list of paths.',
    'corrupt.group_active'           => 'it sets highlight paths on a section, which has none of its own.',
    'corrupt.group_moved'            => 'it moves a section into another section, and a section has no parent.',
    'corrupt.group_icon'             => 'it sets an icon on a section, which declares none.',
);
