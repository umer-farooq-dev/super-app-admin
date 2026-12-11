@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <style>
        .vendor-hours-hint { display: flex; align-items: flex-start; gap: 10px; padding: 8px 12px; border-radius: 5px; background: #EFF4FF; color: #646566; font-size: 14px; line-height: 20px; }
        .vendor-hours-hint > img { flex-shrink: 0; width: 16px; height: 16px; margin-top: 2px; }
    </style>
@endpush

@php($builderOn = (bool) $config->website_builder_status)
@php($ownHoursOn = (bool) $config->store_specific_hours)

<div class="tps">
    <div class="row g-3">
        {{-- Only while the platform has the builder on: the addon published and the switch on
             Business settings > Vendor turned on. With it off there is nothing this toggle could
             grant, so it would read as a promise the panel cannot keep. --}}
        @if($builderAvailable ?? false)
        <div class="col-12">
            <form action="{{ route('admin.users.vendor.settings.update', $vendor->id) }}" method="post" id="website_builder_status_form">
                @csrf
                <input type="hidden" name="website_builder_status" value="{{ $builderOn ? 0 : 1 }}">
            </form>
            <div class="tps-switchbar">
                <div class="d-flex align-items-center gap-3">
                    <span class="tps-card__brand"><i class="tio-website"></i></span>
                    <div class="tps-switchbar__text">
                        <h6>{{ translate('Vendor website builder') }}</h6>
                        <p>{{ translate('Allow this vendor to set up and manage a website for each of their stores.') }}</p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <span class="tps-pill {{ $builderOn ? 'tps-pill--on' : 'tps-pill--off' }}">
                        {{ $builderOn ? translate('messages.Active') : translate('messages.Inactive') }}
                    </span>
                    <label class="toggle-switch toggle-switch-sm p-0 m-0" for="website_builder_status">
                        <input type="checkbox" id="website_builder_status"
                               data-id="website_builder_status"
                               data-type="status"
                               data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                               data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                               data-title-on="{{ translate('Turn on the website builder?') }}"
                               data-title-off="{{ translate('Turn off the website builder?') }}"
                               data-text-on="<p>{{ translate('The vendor can then build a website for each of their stores.') }}</p>"
                               data-text-off="<p>{{ translate('The website builder is switched off for every store this vendor owns.') }}</p>"
                               class="toggle-switch-input dynamic-checkbox" {{ $builderOn ? 'checked' : '' }}>
                        <span class="toggle-switch-label p-0">
                            <span class="toggle-switch-indicator"></span>
                        </span>
                    </label>
                </div>
            </div>
        </div>
        @endif

        {{-- Online shops are always open: with no other store, there are no hours to set. --}}
        @if($showHours)
        <div class="col-12">
            <div class="tps-card">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-time"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Opening hours') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('Common opening hours for all stores under this vendor. A day with no hours is closed.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <form action="{{ route('admin.users.vendor.settings.hours-mode', $vendor->id) }}" method="post" id="store_specific_hours_form">
                        @csrf
                        <input type="hidden" name="store_specific_hours" value="{{ $ownHoursOn ? 0 : 1 }}">
                    </form>
                    <div class="tps-switchbar shadow-none mb-3">
                        <div class="tps-switchbar__text">
                            <h6>{{ translate('Store-specific hours') }}</h6>
                            <p>{{ translate('Stores can override the common vendor schedule with their own hours.') }}</p>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <span class="tps-pill {{ $ownHoursOn ? 'tps-pill--on' : 'tps-pill--off' }}">
                                {{ $ownHoursOn ? translate('messages.Active') : translate('messages.Inactive') }}
                            </span>
                            <label class="toggle-switch toggle-switch-sm p-0 m-0" for="store_specific_hours">
                                <input type="checkbox" id="store_specific_hours" class="toggle-switch-input"
                                       data-title="{{ $ownHoursOn ? translate('Turn off store-specific hours?') : translate('Allow store-specific hours?') }}"
                                       data-text="{{ $ownHoursOn ? translate('Every store goes back to the common opening hours, and any hours a store kept are replaced.') : translate('Each store can then keep its own opening hours instead of the common ones.') }}"
                                       {{ $ownHoursOn ? 'checked' : '' }}>
                                <span class="toggle-switch-label p-0">
                                    <span class="toggle-switch-indicator"></span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="vendor-hours-hint mb-3">
                        <img src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" alt="">
                        <span>{{ translate('Set a common daily time schedule that will apply to all stores under this vendor. If you do not set a schedule here, you can configure a separate daily time schedule for each store.') }}</span>
                    </div>

                    <div id="vendor-schedule">
                        @include('admin-views.vendor-management.partials._schedule', ['slots' => $slots, 'removeRoute' => 'admin.users.vendor.settings.remove-slot', 'addable' => true])
                    </div>
                </div>
            </div>
        </div>
        @else
        <div class="col-12">
            <div class="tps-card">
                <div class="tps-card__body text-muted">
                    {{ translate('This vendor has only online shops. They are always open, so there are no opening hours to set.') }}
                </div>
            </div>
        </div>
        @endif
    </div>
</div>

{{-- One confirm for every change to the hours (the store-specific switch, adding or removing a
     slot), in the zone status dialog's design. The yellow box states the rule behind it. --}}
<div class="modal fade" id="vendor-hours-modal">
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
                        <h5 class="modal-title mb-3" id="vendor-hours-title"></h5>
                        <p id="vendor-hours-text"></p>
                    </div>
                    <div class="admin-alert mb-20 text-left">
                        <span class="text-info fs-16">
                            <i class="tio-light-on"></i>
                        </span>
                        <span>
                            {{ translate('Changing these hours resets the schedule of every store this vendor owns, including any store keeping its own hours.') }}
                            @if($ownHoursOn)
                                {{ translate('A store may set its own hours again afterwards on its settings page.') }}
                            @else
                                {{ translate('Turn on store-specific hours to let a store keep its own.') }}
                            @endif
                            {{ translate('Online shops are always open and keep their own hours.') }}
                        </span>
                    </div>
                    <div class="btn--container justify-content-center">
                        <button type="button" class="btn btn--reset min-w-120px" data-dismiss="modal">{{ translate('messages.Cancel') }}</button>
                        <button type="button" id="vendor-hours-confirm" class="btn btn--primary min-w-120px">{{ translate('Continue anyway') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="vendorSlotModal" tabindex="-1" role="dialog" aria-labelledby="vendorSlotTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <form id="vendor-slot-form">
                @csrf
                <div class="modal-header modal-header--pro">
                    <span class="modal-header__icon" aria-hidden="true"><i class="tio-calendar"></i></span>
                    <h5 class="modal-title" id="vendorSlotTitle">{{ translate('Add hours') }}</h5>
                    <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="{{ translate('Close') }}"><span class="tio-clear" aria-hidden="true"></span></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="day" id="vendor-slot-day">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="input-label" for="vendor-slot-start">{{ translate('messages.Start time') }}</label>
                            <input type="time" class="form-control" name="start_time" id="vendor-slot-start" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="input-label" for="vendor-slot-end">{{ translate('messages.End time') }}</label>
                            <input type="time" class="form-control" name="end_time" id="vendor-slot-end" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('Cancel') }}</button>
                    <button type="submit" class="btn btn--primary"><i class="tio-checkmark-circle-outlined"></i> {{ translate('messages.Save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('script_2')
    <script>
        "use strict";
        // Resolves true on the confirm button, false when the dialog closes any other way.
        let answerHoursChange = null;
        const confirmHoursChange = (title, text) => new Promise(resolve => {
            $('#vendor-hours-title').text(title);
            $('#vendor-hours-text').text(text);
            answerHoursChange = resolve;
            $('#vendor-hours-modal').modal('show');
        });
        $('#vendor-hours-confirm').on('click', function () {
            answerHoursChange?.(true);
            answerHoursChange = null;
            $('#vendor-hours-modal').modal('hide');
        });
        $('#vendor-hours-modal').on('hidden.bs.modal', function () {
            answerHoursChange?.(false);
            answerHoursChange = null;
        });
        const confirmCommonHoursChange = () => confirmHoursChange(
            @json(translate('This changes every store')),
            @json(translate('These are the common opening hours. Saving resets the schedule of every store this vendor owns, including any store that keeps its own hours.'))
        );

        $('#store_specific_hours').on('click', async function (e) {
            e.preventDefault();
            if (await confirmHoursChange($(this).data('title'), $(this).data('text'))) {
                $('#store_specific_hours_form').submit();
            }
        });

        $(document).on('click', '.js-add-slot', function () {
            $('#vendor-slot-form')[0].reset();
            $('#vendor-slot-day').val($(this).data('day'));
            $('#vendorSlotTitle').text(@json(translate('Add hours for')) + ' ' + $(this).data('day-name'));
            $('#vendorSlotModal').modal('show');
        });

        $(document).on('submit', '#vendor-slot-form', async function (e) {
            e.preventDefault();
            // One dialog at a time: Bootstrap 4 does not stack modals cleanly.
            await new Promise(resolve => $('#vendorSlotModal').one('hidden.bs.modal', resolve).modal('hide'));
            if (! await confirmCommonHoursChange()) {
                $('#vendorSlotModal').modal('show');
                return;
            }

            $.post({
                url: @json(route('admin.users.vendor.settings.add-slot', $vendor->id)),
                data: $(this).serialize(),
                success: function (data) {
                    if (data.errors) {
                        data.errors.forEach(error => toastr.error(error.message));
                        $('#vendorSlotModal').modal('show');
                        return;
                    }
                    $('#vendor-schedule').html(data.view);
                    toastr.success(@json(translate('Added successfully')));
                },
                error: () => toastr.error(@json(translate('messages.Something went wrong'))),
            });
        });

        $(document).on('click', '.js-remove-slot', async function () {
            const url = $(this).data('url');
            if (! await confirmCommonHoursChange()) return;

            $.get(url, data => {
                $('#vendor-schedule').html(data.view);
                toastr.success(@json(translate('Deleted successfully')));
            }).fail(() => toastr.error(@json(translate('messages.Something went wrong'))));
        });
    </script>
@endpush
