@extends('layouts.vendor.app')

@section('title', translate('Business setting'))

@push('css_or_js')
    {{-- `.admin-alert` (the hours notice) lives in admin-shared.css, which the layout does not
    load — every page using the class loads it itself. --}}
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
    {{-- The Opening hours card uses the admin vendor settings' card (tps-*) and hint. --}}
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <style>
        .vendor-hours-hint { display: flex; align-items: flex-start; gap: 10px; padding: 8px 12px; border-radius: 5px; background: #EFF4FF; color: #646566; font-size: 14px; line-height: 20px; }
        .vendor-hours-hint > img { flex-shrink: 0; width: 16px; height: 16px; margin-top: 2px; }
    </style>
@endpush

{{-- The vendor-level settings every store follows (multi-store plan, decisions #21, #24). --}}
@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title"><i class="tio-settings-outlined"></i>
                <span>{{ translate('Business setting') }}</span>
            </h1>
        </div>

        @if($builderAvailable)
            <form action="{{ route('vendor.business.settings.website-builder') }}" method="post">
                @csrf
                <div class="card mb-3">
                    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <h5 class="mb-1">{{ translate('Vendor website builder') }}</h5>
                            <p class="fs-12 mb-0">
                                {{ translate('Enable this option to set up and manage your own website — one for each store, picked from the switcher.') }}
                            </p>
                        </div>
                        <label
                            class="toggle-switch toggle-switch-sm d-flex justify-content-between border rounded px-3 form-control m-0"
                            style="max-width:340px" for="website_builder_status">
                            <span class="pr-2">{{ translate('messages.Status') }}</span>
                            <input type="hidden" name="website_builder_status" value="0">
                            <input type="checkbox" class="toggle-switch-input" id="website_builder_status"
                                name="website_builder_status" value="1" {{ $config->website_builder_status ? 'checked' : '' }}>
                            <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                        </label>
                    </div>
                </div>
                <div class="btn--container justify-content-end mb-3">
                    <button type="reset" class="btn btn--reset">{{ translate('messages.Reset') }}</button>
                    <button type="submit" class="btn btn--primary">{{ translate('messages.Save') }}</button>
                </div>
            </form>
        @endif

        {{-- Online shops are always open: with no other store, there are no hours to set. --}}
        @if($showHours)
        {{-- Laid out as the admin's vendor settings (Opening hours card): an icon head, the
             store-specific switch as its own row, the notice, then the week. --}}
        <div class="tps">
        <div class="tps-card">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-time"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Opening hours') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('The hours customers can order from you. A day with no hours is closed.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <form action="{{ route('vendor.business.settings.hours-mode') }}" method="post" class="m-0"
                    id="hours-mode-form">
                    @csrf
                    <input type="hidden" name="store_specific_hours" value="0">
                    <div class="tps-switchbar shadow-none mb-3">
                        <div class="tps-switchbar__text">
                            <h6>{{ translate('Store-specific hours') }}</h6>
                            <p>{{ translate('Stores can override the common vendor schedule with their own hours.') }}</p>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <span class="tps-pill {{ $config->store_specific_hours ? 'tps-pill--on' : 'tps-pill--off' }}">
                                {{ $config->store_specific_hours ? translate('messages.Active') : translate('messages.Inactive') }}
                            </span>
                            <label class="toggle-switch toggle-switch-sm p-0 m-0" for="store_specific_hours">
                                <input type="checkbox" class="toggle-switch-input" id="store_specific_hours"
                                    name="store_specific_hours" value="1" {{ $config->store_specific_hours ? 'checked' : '' }}
                                    onchange="this.form.submit()">
                                <span class="toggle-switch-label p-0"><span class="toggle-switch-indicator"></span></span>
                            </label>
                        </div>
                    </div>
                </form>
                <div class="vendor-hours-hint mb-3">
                    <img src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" alt="">
                    <span>
                        {{ translate('Changing these hours resets the schedule of every store this vendor owns, including any store keeping its own hours.') }}
                        @if($config->store_specific_hours)
                            {{ translate('A store may set its own hours again afterwards on its settings page.') }}
                        @else
                            {{ translate('Turn on store-specific hours to let a store keep its own.') }}
                        @endif
                        {{ translate('Online shops are always open and keep their own hours.') }}
                    </span>
                </div>
                <div id="vendor-schedule">
                    @include('admin-views.vendor-management.partials._schedule', ['slots' => $slots, 'removeRoute' => 'vendor.business.settings.remove-slot', 'addable' => true])
                </div>
            </div>
        </div>
        </div>

        <div class="modal fade" id="vendorSlotModal" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="vendorSlotTitle">{{ translate('Add hours') }}</h5>
                        <button type="button" class="close" data-dismiss="modal"
                            aria-label="{{ translate('Close') }}">&times;</button>
                    </div>
                    <div class="modal-body">
                        <form id="vendor-slot-form">
                            @csrf
                            <input type="hidden" name="day" id="vendor-slot-day">
                            <div class="form-group">
                                <label class="input-label"
                                    for="vendor-slot-start">{{ translate('messages.Start time') }}</label>
                                <input type="time" class="form-control" name="start_time" id="vendor-slot-start" required>
                            </div>
                            <div class="form-group">
                                <label class="input-label"
                                    for="vendor-slot-end">{{ translate('messages.End time') }}</label>
                                <input type="time" class="form-control" name="end_time" id="vendor-slot-end" required>
                            </div>
                            <button type="submit" class="btn btn--primary w-100">{{ translate('messages.Submit') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        @else
        <div class="card">
            <div class="card-body text-muted">
                {{ translate('Online shops are always open, so there are no opening hours to set.') }}
            </div>
        </div>
        @endif

    </div>
@endsection

@push('script_2')
    <script>
        "use strict";
        // Editing the common hours rewrites every store's schedule, an overriding one included,
        // so both edits confirm first. Resolves true when the vendor chose "Continue anyway".
        const confirmCommonHoursChange = () => Swal.fire({
            title: @json(translate('This changes every store')),
            text: @json(translate('These are your common opening hours. Saving resets the schedule of every store you own, including any store that keeps its own hours.')),
            type: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#00868F',
            cancelButtonText: @json(translate('Cancel')),
            confirmButtonText: @json(translate('Continue anyway')),
            reverseButtons: true,
        }).then(result => !!result.value);

        // The schedule list is re-rendered over ajax after every change, so the handlers are delegated.
        $(document).on('click', '.js-add-slot', function () {
            $('#vendor-slot-form')[0].reset();
            $('#vendor-slot-day').val($(this).data('day'));
            $('#vendorSlotTitle').text(@json(translate('Add hours for')) + ' ' + $(this).data('day-name'));
            $('#vendorSlotModal').modal('show');
        });

        $(document).on('submit', '#vendor-slot-form', async function (e) {
            e.preventDefault();
            if (! await confirmCommonHoursChange()) return;

            $.post({
                url: @json(route('vendor.business.settings.add-slot')),
                data: $(this).serialize(),
                success: function (data) {
                    if (data.errors) {
                        data.errors.forEach(error => toastr.error(error.message));
                        return;
                    }
                    $('#vendor-schedule').html(data.view);
                    $('#vendorSlotModal').modal('hide');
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
            });
        });
    </script>
@endpush