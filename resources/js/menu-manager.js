/**
 * Menu Manager — the admin page's only script.
 *
 * Served by `plugin.acelle.menu.asset.js`; loaded from the parent view's
 * @section('scripts'). No partial on this page carries a <script> tag.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * WHAT THIS FILE IS, AND IS NOT
 *
 * It is an ENHANCEMENT. Every control it touches already works without it:
 *
 *   · ↑ / ↓ are real <button type="submit"> controls that post
 *     move_up=<key> / move_down=<key> together with the current order, and the
 *     server performs the single-step move and saves it;
 *   · Edit / Item settings are real links to real pages.
 *
 * With this file present, ↑ / ↓ move the row in the DOM instead of round-
 * tripping, drag-and-drop is layered on for pointer users, and the page's ONE
 * Save order bar appears as soon as any order differs from what was rendered.
 * Save posts every CHANGED scope — the sections, or one section's entries — in
 * one request, all or nothing (plugin.acelle.menu.order.batch). Only changed
 * ones: the server stores a position for every key it is sent, so an unchanged
 * section sent along would be pinned to today's order. Discard puts the rows
 * back, in the page. Nothing here posts on drop: a half-applied ordering must
 * not be reachable.
 *
 * KEYBOARD FIRST. The ↑ / ↓ buttons are the primary control, focusable and
 * operable by Enter or Space, and focus follows the row it moved. The drag
 * handle is aria-hidden, has no tabindex, and is not even displayed until this
 * script marks the tree ready — a drag affordance that cannot drag is worse
 * than none.
 *
 * ORDER IS READ FROM THE DOM, NEVER FROM A PARALLEL LIST. The save reads each
 * container's [data-menu-node] children in document order at the moment Save is
 * pressed; the only other list is the order as first rendered, kept to know
 * what changed and to Discard back to it.
 *
 * Public surface (mirrors ChannelPriorityLadder.js):
 *   window.McMenuManager.mount(root)       the tree page
 *   window.McMenuManager.mountForm(scope)  a form, in the side panel or a page
 * Both are idempotent; re-mounting is a no-op.
 */
(function () {
    'use strict';

    /* ===================================================================== */
    /*  Small helpers                                                        */
    /* ===================================================================== */

    /** @returns {HTMLElement[]} */
    function nodesIn(container) {
        return Array.prototype.slice.call(container.querySelectorAll(':scope > [data-menu-node]'));
    }

    /** The container whose direct [data-menu-node] children are the ordered set. */
    function scopeOf(node) {
        return node.parentNode;
    }

    /** @returns {string[]} the container's node keys, in document order */
    function keyList(container) {
        return nodesIn(container).map(function (n) { return n.getAttribute('data-menu-key'); });
    }

    /**
     * Every ordered container on the page: the tree, whose direct nodes are the
     * sections, and each section's entry list.
     *
     * @returns {HTMLElement[]}
     */
    function containersOf(root) {
        return [root.querySelector('[data-menu-tree]')].concat(
            Array.prototype.slice.call(root.querySelectorAll('[data-menu-rows]'))
        );
    }

    /** The key of the section whose entries a [data-menu-rows] container holds. */
    function sectionKeyOf(container) {
        return container.closest('[data-menu-node][data-menu-is-group="1"]').getAttribute('data-menu-key');
    }

    /* ===================================================================== */
    /*  Dirty tracking — one explicit save, and a visible reason to press it  */
    /* ===================================================================== */

    /** @type {WeakMap<Element, string[]>} container → key order as first rendered */
    var pristine = new WeakMap();

    function markPristine(container) {
        pristine.set(container, keyList(container));
    }

    function isDirty(container) {
        return pristine.get(container).join('\u0000') !== keyList(container).join('\u0000');
    }

    function anythingDirty(root) {
        return containersOf(root).some(isDirty);
    }

    /** Show the Save order bar while any order differs from the rendered one. */
    function refreshSaveBar(root) {
        root.querySelector('[data-menu-save-bar]').classList.toggle('is-visible', anythingDirty(root));
    }

    /* ===================================================================== */
    /*  Save and discard                                                     */
    /* ===================================================================== */

    function hiddenInput(form, name, value) {
        var input = document.createElement('input');

        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }

    /**
     * Post every CHANGED scope in one request. See BatchOrderRequest for the
     * shape, and for why an unchanged scope must not be sent.
     */
    function save(root, button) {
        var bar = root.querySelector('[data-menu-save-bar]');
        var form = document.createElement('form');

        form.method = 'POST';
        form.action = bar.getAttribute('data-menu-save-url');
        form.style.display = 'none';

        hiddenInput(form, '_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
        hiddenInput(form, 'locale', bar.getAttribute('data-menu-locale'));

        containersOf(root).forEach(function (container) {
            if (!isDirty(container)) {
                return;
            }

            var name = container.hasAttribute('data-menu-tree')
                ? 'sections[]'
                : 'entries[' + sectionKeyOf(container) + '][]';

            keyList(container).forEach(function (key) { hiddenInput(form, name, key); });
        });

        // The save navigates away; the unsaved-changes guard must not stop it.
        root.dataset.menuSaving = '1';

        // A roundtrip, so the button shows it at once: disabled, spinning. The
        // Discard beside it goes too — discarding mid-save would change nothing
        // the request already carries.
        button.disabled = true;
        button.classList.add('is-loading');
        bar.querySelector('[data-menu-discard]').disabled = true;

        document.body.appendChild(form);
        form.submit();
    }

    /** Put every moved row back where the page rendered it. No request. */
    function discard(root) {
        containersOf(root).forEach(function (container) {
            if (!isDirty(container)) {
                return;
            }

            var byKey = {};

            nodesIn(container).forEach(function (n) { byKey[n.getAttribute('data-menu-key')] = n; });

            // Appending in the rendered order rebuilds it: each append moves the
            // node to the end. Keys never change in the page, so every one is
            // there — an undefined here is a bug, and appendChild says so.
            pristine.get(container).forEach(function (key) { container.appendChild(byKey[key]); });

            refreshBoundaries(container);
        });

        refreshSaveBar(root);
    }

    /* ===================================================================== */
    /*  Boundary state on the nudge buttons                                  */
    /* ===================================================================== */

    /**
     * A node's OWN nudge button.
     *
     * Scoped by `data-menu-move-for` rather than by a bare descendant query: a
     * group card contains its own ↑/↓ AND every one of its items', so a plain
     * node.querySelector('[data-menu-move="up"]') would depend on document
     * order to pick the right one. Quoting the key needs no escaping because
     * NavKey's grammar admits neither a quote nor a backslash.
     */
    function moveButton(node, direction) {
        var key = node.getAttribute('data-menu-key');

        return node.querySelector(
            '[data-menu-move="' + direction + '"][data-menu-move-for="' + key + '"]'
        );
    }

    /**
     * Disable ↑ on the first node and ↓ on the last, so a keyboard user is not
     * told a move happened when it did not. Without this script the server
     * clamps instead — a no-op move, not an error.
     */
    function refreshBoundaries(container) {
        var nodes = nodesIn(container);

        nodes.forEach(function (node, index) {
            var up = moveButton(node, 'up');
            var down = moveButton(node, 'down');

            if (up) {
                up.disabled = index === 0;
            }

            if (down) {
                down.disabled = index === nodes.length - 1;
            }
        });
    }

    /* ===================================================================== */
    /*  Moving                                                               */
    /* ===================================================================== */

    /** node → its pending clean-up timer, so a second move restarts the effect. */
    var flashTimers = new WeakMap();

    /**
     * Fade the moved node in at its new place (menu-manager.css, .is-just-moved).
     *
     * @param {HTMLElement} node
     * @param {'below'|'above'|null} from  the side it arrived from — an arrow move
     *        slides it in from there; a drop only fades it.
     */
    function flash(node, from) {
        window.clearTimeout(flashTimers.get(node));

        // Restart the animation when the same node is moved again before the
        // last one finished: drop the class, force a reflow, add it back.
        node.classList.remove('is-just-moved');
        void node.offsetWidth;

        if (from === null) {
            node.removeAttribute('data-menu-moved-from');
        } else {
            node.setAttribute('data-menu-moved-from', from);
        }

        node.classList.add('is-just-moved');

        flashTimers.set(node, window.setTimeout(function () {
            node.classList.remove('is-just-moved');
            node.removeAttribute('data-menu-moved-from');
        }, 1500));
    }

    /**
     * The side a node arrives from when it moves in `direction`. Total over the
     * two directions nudge() accepts.
     *
     * @param {'up'|'down'} direction
     * @returns {'below'|'above'}
     */
    function arrivesFrom(direction) {
        if (direction === 'up') {
            return 'below';
        }

        if (direction === 'down') {
            return 'above';
        }

        throw new Error('[menu] unknown move direction: ' + direction);
    }

    /**
     * @param {HTMLElement} node
     * @param {'up'|'down'} direction
     * @returns {boolean} whether anything moved
     */
    function nudge(node, direction) {
        var container = scopeOf(node);
        var siblings = nodesIn(container);
        var index = siblings.indexOf(node);

        if (direction === 'up') {
            if (index <= 0) {
                return false;
            }

            container.insertBefore(node, siblings[index - 1]);

            return true;
        }

        if (direction === 'down') {
            if (index === -1 || index >= siblings.length - 1) {
                return false;
            }

            // insertBefore(nextSibling.nextSibling) is the standard "move after
            // the next one"; when the next one is last, the reference is null
            // and the node is appended, which is the same result.
            container.insertBefore(node, siblings[index + 1].nextSibling);

            return true;
        }

        // Total over the two directions this function accepts. An unknown third
        // value is a bug in the markup, and throwing names it at the callsite
        // instead of quietly doing nothing.
        throw new Error('[menu] unknown move direction: ' + direction);
    }

    /* ===================================================================== */
    /*  Drag and drop — pointer sugar over the same DOM move                 */
    /* ===================================================================== */

    /**
     * The node in the dragged node's OWN list that the pointer is over, or null
     * when there is none — a drop is then refused.
     *
     * The pointer is usually over something NESTED in the target, not the target
     * itself: dragging a section across another section's body puts it over one
     * of that section's entries. So the walk goes outward from the innermost node
     * to the one that sits in the dragged node's list. (Taking the innermost node
     * as the target — what this did before — refused every section drop except
     * one aimed exactly at a header band.)
     *
     * A drop only ever lands in the SAME list. Dragging an entry into a different
     * section is deliberately not a gesture here: that is a `move`, stored in a
     * different column, with its own explicit "Move to section" field. Silently
     * turning a drag into a move would make two stored states look like one.
     *
     * @returns {HTMLElement|null}
     */
    function dropTargetFor(target, dragging) {
        var scope = scopeOf(dragging);
        var node = target instanceof Element ? target.closest('[data-menu-node]') : null;

        while (node && scopeOf(node) !== scope) {
            node = node.parentElement ? node.parentElement.closest('[data-menu-node]') : null;
        }

        return node === dragging ? null : node;
    }

    /** Drop before `over`, or after it — by which half of it the pointer is in. */
    function dropsBefore(over, clientY) {
        var box = over.getBoundingClientRect();

        return (clientY - box.top) < (box.height / 2);
    }

    function bindDragAndDrop(root) {
        /** @type {HTMLElement|null} */
        var dragging = null;

        /** @type {HTMLElement|null} the node carrying the drop-target line now */
        var marked = null;

        function unmark() {
            if (marked) {
                marked.classList.remove('is-drop-target', 'is-drop-target-before');
                marked = null;
            }
        }

        // ONE marked node at a time, changed only when the target changes. The
        // marking used to be cleared on every `dragleave`, and the pointer
        // crossing from a row into its own label or badge fires one — so the
        // line flickered out under the pointer and read as "cannot drop here".
        function mark(node, before) {
            if (marked !== node) {
                unmark();
                marked = node;
            }

            node.classList.toggle('is-drop-target-before', before);
            node.classList.toggle('is-drop-target', !before);
        }

        // Only the handle starts a drag: making whole rows draggable steals
        // text selection and click-to-focus from every control inside them.
        root.addEventListener('mousedown', function (e) {
            var handle = e.target.closest('[data-menu-handle]');

            if (!handle) {
                return;
            }

            var node = handle.closest('[data-menu-node]');

            if (node) {
                node.setAttribute('draggable', 'true');
            }
        });

        root.addEventListener('mouseup', function () {
            root.querySelectorAll('[data-menu-node][draggable]').forEach(function (n) {
                n.removeAttribute('draggable');
            });
        });

        root.addEventListener('dragstart', function (e) {
            var node = e.target.closest('[data-menu-node]');

            if (!node) {
                return;
            }

            dragging = node;
            node.classList.add('is-dragging');

            // Firefox refuses to start a drag without transferred data.
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', node.getAttribute('data-menu-key'));
        });

        // Listened on the document, so the line also goes when the pointer
        // leaves the tree — over the sidebar, nothing would be dropped.
        document.addEventListener('dragover', function (e) {
            if (!dragging) {
                return;
            }

            var over = root.contains(e.target) ? dropTargetFor(e.target, dragging) : null;

            if (!over) {
                unmark();

                return;   // no preventDefault: the browser shows "no drop"
            }

            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';

            mark(over, dropsBefore(over, e.clientY));
        });

        root.addEventListener('drop', function (e) {
            if (!dragging) {
                return;
            }

            var over = dropTargetFor(e.target, dragging);

            if (!over) {
                return;
            }

            e.preventDefault();

            var container = scopeOf(over);

            container.insertBefore(dragging, dropsBefore(over, e.clientY) ? over : over.nextSibling);

            unmark();
            flash(dragging, null);

            refreshBoundaries(container);
            refreshSaveBar(root);
        });

        root.addEventListener('dragend', function () {
            if (dragging) {
                dragging.classList.remove('is-dragging');
                dragging.removeAttribute('draggable');
                dragging = null;
            }

            unmark();
        });
    }

    /* ===================================================================== */
    /*  mount() — the tree page                                              */
    /* ===================================================================== */

    function mount(root) {
        if (!root || root.dataset.menuMounted === '1') {
            return;
        }

        root.dataset.menuMounted = '1';

        var tree = root.querySelector('[data-menu-tree]');

        if (!tree) {
            return;   // an empty menu renders the empty state and no tree
        }

        // Reveal the drag handles. They are display:none until this attribute
        // lands, so a script that failed to load leaves no dead affordance.
        tree.setAttribute('data-menu-dnd-ready', '1');

        containersOf(root).forEach(function (container) {
            markPristine(container);
            refreshBoundaries(container);
        });

        refreshSaveBar(root);

        // ── Save order / Discard changes ──────────────────────────────────
        root.addEventListener('click', function (e) {
            var saveButton = e.target.closest('[data-menu-save]');

            if (saveButton) {
                save(root, saveButton);

                return;
            }

            if (e.target.closest('[data-menu-discard]')) {
                discard(root);
            }
        });

        // Back/forward can restore the page as Save left it: mid-save, buttons
        // disabled. Nothing is in flight then. (The platform's own pageshow
        // handler clears .is-loading; this clears what is ours.)
        window.addEventListener('pageshow', function () {
            root.dataset.menuSaving = '0';
            root.querySelectorAll('[data-menu-save], [data-menu-discard]').forEach(function (b) {
                b.disabled = false;
            });
        });

        // ── Keyboard / click nudging ──────────────────────────────────────
        root.addEventListener('click', function (e) {
            var button = e.target.closest('[data-menu-move]');

            if (!button || button.disabled) {
                return;
            }

            var node = button.closest('[data-menu-node]');

            if (!node) {
                return;
            }

            // Only now do we take over from the server. preventDefault() also
            // suppresses the global button spinner, which is correct: no
            // request is being made.
            e.preventDefault();

            var container = scopeOf(node);

            if (nudge(node, button.getAttribute('data-menu-move'))) {
                flash(node, arrivesFrom(button.getAttribute('data-menu-move')));
                refreshBoundaries(container);
                refreshSaveBar(root);

                // Focus follows the row. Re-querying rather than reusing the
                // captured reference because refreshBoundaries() may have just
                // disabled this very button at its new boundary position, in
                // which case focus goes to its partner instead of nowhere.
                var again = moveButton(node, button.getAttribute('data-menu-move'));

                if (again && !again.disabled) {
                    again.focus();
                } else {
                    var partner = moveButton(node, button.getAttribute('data-menu-move') === 'up' ? 'down' : 'up');

                    if (partner && !partner.disabled) {
                        partner.focus();
                    }
                }
            }
        });

        bindDragAndDrop(root);

        // ── The unsaved-order guard ───────────────────────────────────────
        // Reordering is DOM-local until Save order is pressed; leaving the page
        // would throw it away with no trace. One explicit save deserves one
        // explicit warning — and it fires for EVERY other way off the page,
        // another form's submit included. (A submit listener used to clear
        // every scope's dirty state on any submit in the page, so saving one
        // section's order silently dropped the moves made in another.)
        window.addEventListener('beforeunload', function (e) {
            if (root.dataset.menuSaving === '1' || !anythingDirty(root)) {
                return undefined;
            }

            e.preventDefault();
            e.returnValue = '';   // the only wording modern browsers honour

            return '';
        });
    }

    /* ===================================================================== */
    /*  mountForm() — the node form and the custom item/group form           */
    /* ===================================================================== */

    /** Radio cards need their .active class kept in sync (UI.md wiring). */
    function bindRadioCards(scope) {
        scope.querySelectorAll('.mc-radio-cards').forEach(function (group) {
            if (group.dataset.menuBound === '1') {
                return;
            }

            group.dataset.menuBound = '1';

            group.addEventListener('change', function (e) {
                var input = e.target.closest('.mc-radio-card-input');

                if (!input) {
                    return;
                }

                group.querySelectorAll('.mc-radio-card').forEach(function (card) {
                    card.classList.remove('active');
                });

                if (input.checked) {
                    input.closest('.mc-radio-card').classList.add('active');
                }
            });
        });
    }

    /**
     * Keep the anchor choices consistent with the placement.
     *
     * The rules are the server's, restated here so an admin is not offered a
     * combination that will be refused:
     *   after / before  → any node; "the end of the menu" is not an anchor
     *   append (item)   → a section
     *   append (section)→ the end of the menu, and nothing else
     *   prepend (item)  → a section
     *   prepend (section)→ the START of the menu, and nothing else. Mirrors
     *                     append (section) exactly; both name no sibling. The
     *                     option used to be disabled in the markup, because the
     *                     platform shipped prependToGroup() for items and no
     *                     prependGroup() for sections.
     *
     * Options are DISABLED, never removed: a removed option would take the
     * stored value with it and silently rewrite what the admin had chosen.
     */
    function applyAnchorRules(form) {
        var placement = form.querySelector('[data-menu-placement]');
        var anchor = form.querySelector('[data-menu-anchor]');

        if (!placement || !anchor) {
            return;
        }

        var isGroup = form.getAttribute('data-menu-is-group') === '1';
        var mode = placement.value;

        Array.prototype.forEach.call(anchor.options, function (option) {
            var isSurfaceEnd = option.value === '';
            var isGroupNode = option.getAttribute('data-menu-anchor-is-group') === '1';
            var allowed;

            if (mode === 'after' || mode === 'before') {
                allowed = !isSurfaceEnd;
            } else if (mode === 'append') {
                allowed = isGroup ? isSurfaceEnd : (!isSurfaceEnd && isGroupNode);
            } else if (mode === 'prepend') {
                allowed = isGroup ? isSurfaceEnd : (!isSurfaceEnd && isGroupNode);
            } else {
                // The <select> is a closed list; anything else means the markup
                // and this function have drifted apart, and that must be loud.
                throw new Error('[menu] unknown placement: ' + mode);
            }

            option.disabled = !allowed;
            option.hidden = !allowed;
        });

        // If the stored selection just became invalid, land on the first thing
        // that is valid rather than leaving a disabled option selected — a
        // disabled selected option submits its value and the server would
        // reject it with no hint of why.
        if (anchor.selectedOptions.length && anchor.selectedOptions[0].disabled) {
            var firstAllowed = Array.prototype.find.call(anchor.options, function (o) { return !o.disabled; });

            anchor.value = firstAllowed ? firstAllowed.value : '';
        }
    }

    /**
     * Keep each language box's placeholder showing the name that language will
     * ACTUALLY get if it is left blank.
     *
     * The server renders the placeholder correctly for the page as loaded. It
     * cannot know what the admin types into the shared box a second later, and a
     * placeholder still quoting the old shared name would promise the wrong
     * inheritance while they look straight at it.
     *
     * PROGRESSIVE, not required. With JavaScript off the placeholders are simply
     * the ones the server rendered — the boxes still submit, the disclosure still
     * opens (it is a real <details>), and the resolution the server performs on
     * save is unchanged. Nothing here is a validation rule or a value.
     */
    /**
     * Icon picker: click a tile to choose, type to filter, preview what you get.
     *
     * The field WORKS WITHOUT THIS. The grid is server-rendered inside a native
     * <details>, so with JavaScript off an admin opens it, reads the names and
     * types one into the box — which is exactly what the field was before, plus
     * pictures. Everything below is the convenience layer, and it is written to
     * fail closed: if a hook is missing the field degrades to that same box
     * rather than throwing on every keystroke.
     *
     * The preview CLONES the tile's markup instead of building an SVG. The host
     * owns those shapes (mc-icon.blade.php is a 130-arm switch); re-implementing
     * even one of them here would be a second copy of a thing that changes.
     */
    function bindIconPicker(scope) {
        Array.prototype.forEach.call(
            scope.querySelectorAll('[data-menu-icon-field]'),
            function (field) {
                if (field.dataset.menuBound === '1') {
                    return;
                }

                field.dataset.menuBound = '1';

                var input = field.querySelector('[data-menu-icon-input]');
                var preview = field.querySelector('[data-menu-icon-preview]');
                var grid = field.querySelector('[data-menu-icon-grid]');
                var search = field.querySelector('[data-menu-icon-search]');
                var empty = field.querySelector('[data-menu-icon-empty]');

                if (!input || !grid) {
                    return;
                }

                var tiles = Array.prototype.slice.call(
                    grid.querySelectorAll('[data-menu-icon-option]')
                );

                function tileFor(name) {
                    for (var i = 0; i < tiles.length; i++) {
                        if (tiles[i].getAttribute('data-menu-icon-option') === name) {
                            return tiles[i];
                        }
                    }

                    return null;
                }

                function syncPreview() {
                    // The typed value wins; a blank box falls back to the
                    // placeholder, which is the icon the entry actually renders
                    // with today. Neither means "draw nothing", not "draw a
                    // guess".
                    var name = input.value.trim() || input.getAttribute('placeholder') || '';
                    var tile = name ? tileFor(name) : null;

                    tiles.forEach(function (t) {
                        t.classList.toggle(
                            'is-selected',
                            t.getAttribute('data-menu-icon-option') === input.value.trim()
                        );
                    });

                    if (!preview) {
                        return;
                    }

                    if (tile) {
                        // Everything except the caption — the tile carries a name
                        // label the preview square has no room for.
                        var art = tile.querySelector('.mc-icon, svg, .material-symbols-rounded');
                        preview.innerHTML = art ? art.outerHTML : '';

                        return;
                    }

                    if (name) {
                        // Not one of ours: the host also renders any Material
                        // Symbols ligature, so show it as one. An unknown word
                        // simply draws nothing, which is the honest preview of
                        // what the server will refuse.
                        var span = document.createElement('span');
                        span.className = 'material-symbols-rounded';
                        span.textContent = name;
                        preview.innerHTML = '';
                        preview.appendChild(span);

                        return;
                    }

                    preview.innerHTML = '';
                }

                grid.addEventListener('click', function (e) {
                    var tile = e.target.closest('[data-menu-icon-option]');

                    if (!tile) {
                        return;
                    }

                    input.value = tile.getAttribute('data-menu-icon-option');
                    // Tell any listener the value moved. Setting .value alone
                    // fires nothing, and a form that validates on input would
                    // never learn the field is now filled.
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    syncPreview();
                });

                input.addEventListener('input', syncPreview);

                if (search) {
                    search.addEventListener('input', function () {
                        var term = search.value.trim().toLowerCase();
                        var shown = 0;

                        tiles.forEach(function (t) {
                            var hit = t.getAttribute('data-menu-icon-option').indexOf(term) !== -1;
                            t.hidden = !hit;
                            shown += hit ? 1 : 0;
                        });

                        if (empty) {
                            empty.hidden = shown !== 0;
                        }
                    });
                }

                syncPreview();
            }
        );
    }

    function bindSharedLabel(scope) {
        var shared = scope.querySelector('[data-menu-shared-label]');

        if (!shared || shared.dataset.menuBound === '1') {
            return;
        }

        shared.dataset.menuBound = '1';

        // What a blank language box falls back to when the shared box is empty:
        // the built-in wording, which the server put on the shared box as ITS
        // placeholder. Empty on the custom form, where a node the admin invented
        // has no built-in wording at all — and there the shared box is required,
        // so that case lasts only until they type.
        var declared = shared.getAttribute('placeholder') || '';
        var boxes = scope.querySelectorAll('[data-menu-language-label]');

        function apply() {
            Array.prototype.forEach.call(boxes, function (box) {
                box.placeholder = shared.value !== '' ? shared.value : declared;
            });
        }

        apply();

        shared.addEventListener('input', apply);
    }

    /** Swap the address help line between the two link kinds. */
    function applyUrlKindHelp(form) {
        var checked = form.querySelector('[data-menu-url-kind] .mc-radio-card-input:checked');
        var help = form.querySelector('[data-menu-url-help]');

        if (!checked || !help) {
            return;
        }

        var text = help.getAttribute('data-menu-url-help-' + checked.value);

        if (text) {
            help.textContent = text;
        }
    }

    function mountForm(scope) {
        if (!scope) {
            return;
        }

        // The tag input renders its chips from data-value, so it has to be
        // initialised every time a form is injected — including into the side
        // panel, which replaces its body wholesale.
        if (window.McTagInput && typeof window.McTagInput.initAll === 'function') {
            window.McTagInput.initAll(scope);
        }

        bindRadioCards(scope);

        // BEFORE the early return below: the wording section is on BOTH forms,
        // and the return only means "this one is not the custom-node form".
        bindSharedLabel(scope);
        bindIconPicker(scope);

        var form = scope.querySelector('[data-menu-custom-form]');

        if (!form || form.dataset.menuBound === '1') {
            return;
        }

        form.dataset.menuBound = '1';

        applyAnchorRules(form);
        applyUrlKindHelp(form);

        form.addEventListener('change', function (e) {
            if (e.target.closest('[data-menu-placement]')) {
                applyAnchorRules(form);
            }

            if (e.target.closest('[data-menu-url-kind]')) {
                applyUrlKindHelp(form);
            }
        });
    }

    window.McMenuManager = {
        mount: mount,
        mountForm: mountForm,
    };
})();
