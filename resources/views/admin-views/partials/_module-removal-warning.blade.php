@php($soloModules = $soloModules ?? [])

<div class="modal fade" id="module-removal-warning-modal">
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
                        <img class="mb-20" src="{{ asset('public/assets/admin/img/modal-error.png') }}" alt=""
                            width="70" height="70">
                        <h5 class="modal-title mb-3">{{ $warningTitle }}</h5>
                    </div>
                    <div class="text-center">
                        <p class="mb-2">{{ $warningBody }}</p>
                        @if (! empty($zoneName))
                            <p class="mb-1"><strong>{{ translate('messages.Zone') }}:</strong> {{ $zoneName }}</p>
                        @endif
                        <p><strong>{{ translate('messages.Modules') }}:</strong> <span id="module-removal-warning-modules"></span></p>
                    </div>
                    <div class="btn--container justify-content-center">
                        <button type="button" class="btn btn--reset min-w-120px"
                            data-dismiss="modal">{{ translate('messages.Cancel') }}</button>
                        <button type="button" id="module-removal-warning-confirm"
                            class="btn btn--primary min-w-120px">{{ translate('Save anyway') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    "use strict";
    (function () {
        const SOLO = @json(array_map('strval', array_keys($soloModules)));
        const NAMES = @json($soloModules);
        const FORM = '#{{ $formId }}';

        const OPENED_WITH = ($('#module_ids').val() || []).map(String);

        let confirmed = false;

        function losing() {
            const selected = ($('#module_ids').val() || []).map(String);

            return OPENED_WITH
                .filter(id => selected.indexOf(id) === -1)
                .filter(id => SOLO.indexOf(id) !== -1)
                .map(id => NAMES[id]);
        }

        $(FORM).on('submit', function (e) {
            if (confirmed) { return; }

            const modules = losing();

            if (modules.length === 0) { return; }

            e.preventDefault();
            e.stopImmediatePropagation();

            $('#module-removal-warning-modules').text(modules.join(', '));
            $('#module-removal-warning-modal').modal('show');
        });

        $(document).on('click', '#module-removal-warning-confirm', function () {
            $('#module-removal-warning-modal').modal('hide');

            confirmed = true;
            $(FORM).submit();
            confirmed = false;
        });
    })();
</script>
