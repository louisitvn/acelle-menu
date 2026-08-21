{{--
    The scripts block shared by the full-page form screens.

    It is a partial rather than duplicated markup because the three form pages
    (node edit, custom create, custom edit) need EXACTLY the same wiring, and a
    copy that drifts is how one of them quietly stops initialising its tag
    input.

    Included only from a parent view's @section('scripts') — never from a
    partial that innerHTML can re-render.
--}}

{{-- The platform's tag-input component, which the ADMIN layout does not load.

     refactor/layouts/app.blade.php and refactor/layouts/automation.blade.php
     both ship TagInput.js; refactor/layouts/admin.blade.php does not, and every
     screen in this plugin extends the admin one. Without it `window.McTagInput`
     is undefined, `[data-mc-tag-input]` never initialises, no `active[]` field
     is ever produced, and creating a menu entry fails validation with "The
     active field is required" — with no way for an admin to get past it.
     Measured in a browser before this line existed.

     Loaded here rather than worked around: the component is the platform's, and
     re-implementing a second tag input inside this plugin would be a second copy
     of a shipped control that drifts. Loading it twice is harmless — initAll()
     skips anything already carrying data-mc-tag-initialized.

     No ?v= cache-buster on purpose: the version string belongs to the platform's
     own asset pipeline ($cssVer, declared inside the layout), not to this
     plugin's release number, and stamping the wrong one would pin an admin to a
     stale copy of a file this plugin does not own. --}}
<script src="{{ asset('refactor/js/TagInput.js') }}"></script>
<script src="{{ route('plugin.acelle.menu.asset.js') }}?v={{ $assetVersion }}"></script>
<script>
    (function () {
        var root = document.querySelector('[data-menu-manager]');

        if (!root) {
            return;
        }

        if (!window.McMenuManager) {
            // Every control on this page is a real form control, so the page
            // still works. Say what is missing instead of failing silently.
            console.warn('[menu] menu-manager.js did not load; the form still submits normally.');
            return;
        }

        McMenuManager.mountForm(root);

        // Destructive posts (reset a customisation, delete a custom item)
        // confirm first when a dialog is available.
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

                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                },
            });
        });
    })();
</script>
