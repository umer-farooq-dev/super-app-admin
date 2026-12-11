{{--
    The warning dialog the admin vehicle list and Vehicle Details use before an action that is hard to
    take back (Status switch, Delete). Same design as the zone panel's #zone-partial-modal.

    A trigger carries data-confirm-title, data-confirm-text, data-confirm-notes (JSON list of lines)
    and either data-confirm-url (go there) or data-confirm-form (submit that form's id). A status
    switch has the class js-vehicle-confirm and stays where it was until "Yes" is pressed; a link has
    the class js-vehicle-confirm-link.
--}}
<div class="modal fade" id="vehicle-confirm-modal">
    <div class="modal-dialog status-warning-modal modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <button type="button" class="close" data-dismiss="modal">
                    <span aria-hidden="true" class="tio-clear"></span>
                </button>
            </div>
            <div class="modal-body pt-0 pb-5">
                <div class="max-349 mx-auto">
                    <div class="text-center">
                        <img class="mb-20" src="{{ asset('public/assets/admin/img/modal-error.png') }}" alt="" width="70" height="70">
                        <h5 class="modal-title mb-3" id="vehicle-confirm-title"></h5>
                    </div>
                    <div class="text-center">
                        <p id="vehicle-confirm-text"></p>
                    </div>
                    <div class="admin-alert mb-20 text-left" id="vehicle-confirm-note-box">
                        <span class="text-info fs-16"><i class="tio-light-on"></i></span>
                        <ul class="mb-0 pl-3" id="vehicle-confirm-notes"></ul>
                    </div>
                    <div class="btn--container justify-content-center">
                        <button type="button" class="btn btn--reset min-w-120px" data-dismiss="modal">{{ translate('No, Cancel') }}</button>
                        <button type="button" id="vehicle-confirm-yes" class="btn btn--primary min-w-120px">{{ translate('Yes, Continue anyway') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- The amber note box (.admin-alert) lives in admin-shared.css, which the layout does not load. --}}
@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
@endpush

@push('script_2')
<script>
    "use strict";
    (function () {
        var $modal = $('#vehicle-confirm-modal');
        var $trigger = null;

        function open($el) {
            $trigger = $el;
            var notes = $el.data('confirm-notes') || [];
            $('#vehicle-confirm-title').text($el.data('confirm-title'));
            $('#vehicle-confirm-text').text($el.data('confirm-text'));
            $('#vehicle-confirm-notes').empty().append(notes.map(function (line) { return $('<li>').text(line); }));
            $('#vehicle-confirm-note-box').toggle(notes.length > 0);
            $modal.modal('show');
        }

        $(document).on('change', '.js-vehicle-confirm', function () {
            this.checked = !this.checked;
            open($(this));
        });

        $(document).on('click', '.js-vehicle-confirm-link', function (event) {
            event.preventDefault();
            open($(this));
        });

        $('#vehicle-confirm-yes').on('click', function () {
            if (!$trigger) {
                return;
            }
            $modal.modal('hide');
            if ($trigger.data('confirm-form')) {
                document.getElementById($trigger.data('confirm-form')).submit();
            } else {
                window.location.href = $trigger.data('confirm-url');
            }
        });
    })();
</script>
@endpush
