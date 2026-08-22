<?php

/*
|------------------------------------------------------------------------------
| acelle/menu — English master translation file.
|------------------------------------------------------------------------------
|
| This is the MASTER the `add_translation_file` hook in ServiceProvider::register()
| points at. Language::dump() copies it into
| storage/app/data/plugins/acelle/menu/lang/{locale}/messages.php on install, and
| `php artisan translation:upgrade` refreshes it; callsites use
| trans('menu::messages.<key>').
|
| HARD RULES this file obeys, and any edit must keep:
|   · FLAT dotted keys only. Not one value is an array — Laravel resolves a
|     literal 'a.b' key BEFORE a nested ['a']['b'], so a file holding both
|     silently serves the flat one and the nested addition never takes effect.
|   · The product name of the platform appears in NO value. Installations
|     rebrand, and a brand baked into a translation string leaks onto a
|     customer-facing screen after every upgrade.
|
| Three deltas from BUILD-SPEC §9, all deliberate and all recorded in
| docs/VIEW-LANG-KEYS.php with the reasoning:
|   1. `tree.highlights_on` is split into `tree.highlights_on_label` +
|      `tree.highlights_none`, because the view renders each pattern as its own
|      selectable chip rather than one interpolated sentence.
|   2. §9's single `tree.hidden_by_plugin` is `tree.hidden_by` (the amber chip
|      on the row) + `form.hidden_by_other` (the same fact in the edit form,
|      beside the control that overrules it) + `doctrine.hidden_by_addons` (the
|      page-level orientation line). All three NAME the add-on, which is what
|      design §8.4 point 6 always asked for; they replace `removed_by_addon`,
|      `form.hidden_locked` and `doctrine.plugin_hidden_not_listed`, whose copy
|      had to say the platform recorded neither who had hidden an entry nor a
|      way back. Its hide() tombstones now, so both are recorded.
|   3. §9's `form.label` ("Label (:locale)") and its companions
|      `form.locale_default`, `form.label_help`, `form.custom_label_help` and
|      `error.default_label_required` are GONE. They described a wording section
|      with one box per installed language and no box meaning "all of them",
|      which made the language an admin had renamed an accident of which box
|      they filled. In their place: `form.label_shared` (the one box on show,
|      stored under the reserved `label_override` key '*'),
|      `form.other_languages*` (the disclosure holding the per-language boxes)
|      and `error.shared_label_required`. `error.label_not_text` and
|      `error.label_too_long` are new, replacing Laravel's own message for a
|      field name that appears on no screen.
|
| `surface.tab` and `form.is_group` from §9 are absent: the surface tab is
| labelled from NavSurface::labelKey() (already translated, already per-surface),
| and item-versus-section is chosen by two separate buttons before the form
| opens, so the form never offers it as a field.
*/

return array (

    // ── Page chrome ──────────────────────────────────────────────────────────
    'page.title'                     => 'Menu Manager',
    'page.subtitle'                  => 'Reorder, rename, hide and extend the menus.',
    'page.edit_title'                => 'Edit menu entry',
    'page.edit_subtitle'             => 'Change how this entry appears. It stays exactly where the application declares it unless you say otherwise.',
    'page.create_title'              => 'New menu entry',
    'page.edit_custom_title'         => 'Menu entry settings',
    'page.language'                  => 'Language',
    'page.create_item_subtitle'      => 'Add a link of your own to this menu.',
    'page.create_group_subtitle'     => 'Add a new section to this menu.',

    // ── The doctrine, on screen ──────────────────────────────────────────────
    'doctrine.title'                 => 'Hiding is about appearance, not access',
    'doctrine.presentation_not_auth' => 'Hiding a menu item changes what people see, not what they may do. The page stays reachable by its URL, and permissions are unchanged. To take access away, change the plan or the permission.',
    'doctrine.hidden_by_addons'      => 'Some entries on this menu are hidden by an add-on: :who. Each one is marked below, and you can override it — open the entry and choose "Always show".',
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
    'tree.hidden_by'                 => 'Hidden by :who',
    'tree.in_hidden_section'         => 'In a hidden section',
    'tree.declared_label'            => 'Originally: :label',
    'tree.highlights_on_label'       => 'Highlights on:',
    'tree.highlights_none'           => 'no paths',
    'tree.active_readonly'           => 'Built-in entries highlight on paths the application controls.',
    'tree.order_hint'                => 'Use the arrows or drag an entry, then save.',
    'tree.order_unsaved'             => 'You have moved entries here and not saved yet.',
    'tree.group_order_hint'          => 'Use the arrows or drag a section, then save.',

    // ── Actions ──────────────────────────────────────────────────────────────
    'action.add_entry'          => 'Add entry',
    'action.add_entry_here'     => 'Add an entry to this section',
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
    'action.show_language'           => 'Show',
    'action.recheck'                 => 'Re-check menu integrity',
    'action.mark_resolved'           => 'Mark resolved',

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
    'confirm.reset'                  => 'This removes your customisation of this entry. If you have reordered its section, the entry moves to the end of it.',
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

    'form.visibility_inherit'        => 'Use the default — show it unless something hides it',
    'form.visibility_hidden'         => 'Hide from the menu',
    'form.visibility_shown'          => 'Always show, even if an add-on hides it',
    'form.hidden_help'               => 'Appearance only — see the note above. The page stays reachable by its address.',
    'form.hidden_by_other'           => 'This entry is hidden by :who. Choose "Always show" above to override that — your choice is applied last and wins.',

    // ── Wording ──────────────────────────────────────────────────────────────
    // ONE box on show, and its copy has to make "every language" unmistakable:
    // the form it replaced rendered a box per installed language with nothing
    // that meant all of them, so which language an admin had renamed was an
    // accident of which box they filled.
    'form.label_shared'              => 'Name (used in every language)',
    'form.label_shared_help'         => 'This name replaces the built-in one everywhere, in every language. Leave it blank to keep the built-in name.',
    'form.custom_label_shared_help'  => 'The name people see, in every language. You can give a language its own name below.',
    'form.other_languages'           => 'Other languages',
    'form.other_languages_help'      => 'Give a language a name of its own. Leave one blank and it uses the name above — or the built-in name, if you left that blank too. The grey text in each box is the name that language will get.',
    'form.other_languages_custom_help' => 'Give a language a name of its own. Leave one blank and it uses the name above. The grey text in each box is the name that language will get.',

    'form.icon'                      => 'Icon',
    'form.icon_browse'          => 'Browse icons',
    'form.icon_search'          => 'Filter by name',
    'form.icon_no_match'        => 'No icon name matches that.',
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

    'form.reset_help'                => 'Removes every change you made to this entry, its saved position included. In a section you have reordered, entries with no saved position come last, so this entry moves to the end.',
    'form.delete_help'               => 'Deletes this entry permanently.',

    // ── Errors printed next to a control ─────────────────────────────────────

    // ── Admin sidebar ────────────────────────────────────────────────────────
    'sidebar.group'                  => 'Menus',
    'sidebar.manager'                => 'Menu Manager',
    'sidebar.faults'                 => 'Menu faults',

    // ─────────────────────────────────────────────────────────────────────────
    // Raised by the CONTROLLERS and the WRITE SERVICES, not by a view.
    //
    // These are the sentences behind Acelle\Menu\Exceptions\InvalidEdit and the
    // validation rules in src/Rules. Every one of them names WHICH rule refused
    // and WHAT to do about it: a refusal an admin cannot act on is only half a
    // refusal.
    // ─────────────────────────────────────────────────────────────────────────

    // Flashes
    'flash.saved'                    => 'Saved.',
    'flash.order_saved'              => 'New order saved.',
    'flash.reset'                    => 'Restored to the built-in setting.',
    'flash.deleted'                  => 'Deleted.',
    'flash.migrated'                 => 'Customisation moved to :key.',
    'flash.recheck_clean'            => 'Menu integrity check passed.',
    'flash.recheck_failed'           => 'Menu integrity check found problems — see the list below.',
    'flash.fault_resolved'           => 'Marked as handled.',
    'flash.fault_already_resolved'   => 'Nothing changed — that problem was already marked as handled, or it has been reported again since this page was drawn.',

    // Key / node existence
    'error.key_not_a_string'         => 'That identifier is not a piece of text.',
    'error.node_unknown'             => 'The menu declares no entry called ":key".',
    'error.anchor_unknown'           => 'The menu declares no entry called ":key" to attach to.',
    'error.anchor_not_a_group'       => '":key" is an entry, not a section, so nothing can be placed inside it.',
    'error.anchor_not_an_item'       => '":key" is a section, not an entry. Choose the entry to sit next to, or place this one inside the section instead.',

    // Identity
    'error.slug_taken'               => 'The identifier ":slug" is already in use by another menu entry.',

    // Wording
    'error.locale_unknown'           => 'This installation has no language ":locale" enabled.',
    'error.shared_label_required'    => 'Enter a name for this entry — an entry you create has no built-in wording to fall back on, so it needs one that applies to every language.',
    'error.label_not_text'           => 'A menu name has to be text.',
    'error.label_too_long'           => 'A menu name can be at most :max characters.',

    // Highlighting
    'error.core_active_readonly'     => 'Built-in entries highlight on paths the application controls; that cannot be changed here.',
    'error.group_has_no_active'      => 'A section has no highlighting of its own — it follows the entries inside it.',

    // Structure
    'error.group_cannot_move'        => 'A section has no parent, so it cannot be moved into one.',

    // Icons and addresses — core refused the value, and says which value.
    'error.icon_not_a_string'        => 'That icon name is not a piece of text.',
    'error.icon_unknown'             => 'The application cannot draw an icon called ":icon".',
    'error.url_not_a_string'         => 'That address is not a piece of text.',
    'error.url_unsafe'               => 'That address cannot be used in a menu link.',

    // Ordering
    'error.order_duplicate_key'      => 'One entry was listed twice in the new order.',
    'error.order_not_a_group'        => '":key" is not a section, so it has no place in the order of sections.',
    'error.order_wrong_group'        => '":key" does not belong to the section ":group".',
    'error.move_ambiguous'           => 'Move up and move down were both requested at once.',
    'error.move_unknown_key'         => '":key" is not in the order that was submitted.',
    'error.move_out_of_range'        => '":key" is already at the end it was asked to move towards.',

    // Repairing an orphan
    'error.migrate_same_key'         => 'That is the identifier the customisation already has. Choose the entry that replaced it.',

    // ─────────────────────────────────────────────────────────────────────────
    // Why a STORED customisation cannot be applied. Only reachable from a row
    // edited directly in the database or written by an older release — every
    // writer refuses all of it — so each sentence names the broken promise
    // rather than blaming the reader for typing it.
    // ─────────────────────────────────────────────────────────────────────────
    'corrupt.label_map'              => 'the wording it stores is not a list of text, one entry per language (plus the entry that applies to every language).',
    'corrupt.active_patterns'        => 'the highlight paths it stores are empty, or are not a list of paths.',
    'corrupt.group_active'           => 'it sets highlight paths on a section, which has none of its own.',
    'corrupt.group_moved'            => 'it moves a section into another section, and a section has no parent.',
    'corrupt.group_icon'             => 'it sets an icon on a section, which declares none.',

    // ─────────────────────────────────────────────────────────────────────────
    // The label a node the admin created falls back to in a language they left
    // blank. Never seen in a language they filled in — label_override wins — and
    // it says what it is rather than printing the internal key.
    // ─────────────────────────────────────────────────────────────────────────
    'custom_item_fallback'           => 'Untitled menu entry',
);
