{{--
    Validation errors, spelled out.

    PURE HTML, no <script>.

    Every message is listed individually rather than collapsed into "please
    check the form": the admin has to be told WHICH field the server refused and
    why. The refusals behind these messages are real domain rules — a core item's
    highlight patterns cannot be edited, a section cannot be moved into another
    section, an empty rename is not a rename — and a vague banner would turn a
    precise refusal into a mystery.
--}}

@if ($errors->any())
    <div class="mc-alert mc-alert-danger" role="alert">
        <div class="mc-alert-icon">
            @include('refactor.components.icons.mc-icon', ['icon' => 'error', 'size' => 18])
        </div>
        <div class="mc-alert-content">
            <div class="mc-alert-title">{{ trans('menu::messages.form.errors_title') }}</div>
            <div class="mc-alert-text">
                <ul style="margin:0;padding-left:var(--space-5);">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif
