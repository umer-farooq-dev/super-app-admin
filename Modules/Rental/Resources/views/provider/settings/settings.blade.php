@extends('layouts.vendor.app')

@section('title',translate('Settings'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/custom.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/store-setup.css') }}">
@endpush

{{--
    Vendor panel → Provider Setup (Figma: Release Content 28792:15994). Built from the panel's
    existing pieces: tps-card, the shared rental flow card, the store setup page's opening-hours
    list and add-hours modal, and the shared meta data section. One form saves everything above
    the opening hours (vendor.provider-setup.update).
--}}
@section('content')
@php
    // `delivery_time` reads "10-20 min". A provider saved without one holds null, and the
    // explode() chains each field used to run straight on it took the whole page down.
    [$pickupMin, $pickupRest] = array_pad(explode('-', (string) $store->delivery_time, 2), 2, '');
    [$pickupMax, $pickupUnit] = array_pad(explode(' ', trim($pickupRest), 2), 2, 'min');
    $pickupZoneIds = json_decode($store->pickup_zone_id ?? '[]', true) ?: [];
    $settingsService = app(\Modules\Rental\Services\RentalProviderSettingsService::class);
    $rentalOptions = $settingsService->forStore($store);
    $limits = $settingsService->tripLimits($store);
    $distanceUnitLabel = app(\App\Services\System\DistanceService::class)->unitLabel();
    $gstOn = (bool) $store->gst_status;
@endphp

<div class="content container-fluid">
    <div class="page-header">
        <h1 class="page-header-title">
            <span class="page-header-icon">
                <img src="{{ asset('public/assets/admin/img/outline/setting.svg') }}" alt="">
            </span>
            <span>{{ translate('Provider setup') }}</span>
        </h1>
    </div>

    <div class="tps sts">
        <div class="tps-card mb-3">
            <div class="tps-card__head align-items-center flex-wrap border-0">
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Temporarily closed') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('messages.Close your provider for a while. Customers can not book your vehicles until you open it again.') }}</p>
                </div>
                <div class="tps-card__aside ml-auto" style="width: 315px; max-width: 100%;">
                    <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control mb-0" for="restaurant-open-status">
                        <span class="pr-1 d-flex align-items-center switch--label">
                            <span class="line--limit-1">{{ translate('messages.Temporarily closed') }}</span>
                        </span>
                        <input type="checkbox" id="restaurant-open-status" class="toggle-switch-input restaurant-open-status" {{ $store->active ? '' : 'checked' }}>
                        <span class="toggle-switch-label text">
                            <span class="toggle-switch-indicator"></span>
                        </span>
                    </label>
                </div>
            </div>
        </div>

        <form action="{{ route('vendor.provider-setup.update') }}" method="post" enctype="multipart/form-data" id="provider-setup-form">
            @csrf
            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('messages.General setup') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('messages.Manage the basic settings that control how you operate on the platform.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div class="bg--secondary rounded p-20">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="tps-field form-group mb-0">
                                    <div class="d-flex align-items-center mb-2" style="height: 26px;">
                                        <span class="tps-field__label mb-0">
                                            {{ translate('Scheduled trip') }}
                                            <span data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('messages.When on, customers can book your vehicles for a later pickup date and time. When off, only instant trips (pickup now) can be booked.') }}">
                                                <i class="tio-info text-muted"></i>
                                            </span>
                                        </span>
                                    </div>
                                    <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control bg-white mb-0" for="schedule_order">
                                        <span class="pr-1 d-flex align-items-center switch--label">
                                            <span class="line--limit-1">{{ translate('messages.Status') }}</span>
                                        </span>
                                        <input type="hidden" name="schedule_order" value="0">
                                        <input type="checkbox" value="1" class="toggle-switch-input" name="schedule_order" id="schedule_order" {{ $store->getRawOriginal('schedule_order') ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="tps-field form-group mb-0">
                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2" style="height: 26px;">
                                        <label class="tps-field__label mb-0" for="gst">
                                            {{ translate('messages.GST') }}
                                            <span data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('messages.If GST is enabled, the GST number will show on the invoice') }}">
                                                <i class="tio-info text-muted"></i>
                                            </span>
                                        </label>
                                        <label class="toggle-switch toggle-switch-sm mb-0" for="gst_status">
                                            <input type="hidden" name="gst_status" value="0">
                                            <input type="checkbox" class="toggle-switch-input" name="gst_status" id="gst_status" value="1" {{ $gstOn ? 'checked' : '' }}>
                                            <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                        </label>
                                    </div>
                                    <input type="text" id="gst" name="gst" class="form-control h--45px" placeholder="{{ translate('messages.GST') }}"
                                           value="{{ old('gst', $store->gst_code) }}" {{ $gstOn ? 'required' : 'readonly' }}>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="min">{{ translate('Approximate pickup time') }}</label>
                                    <div class="custom-group-btn border bg-white">
                                        <div class="item flex-sm-grow-1">
                                            <input id="min" type="number" name="minimum_delivery_time" value="{{ old('minimum_delivery_time', $pickupMin) }}"
                                                   class="form-control h--45px border-0" placeholder="{{ translate('Min') }}: 20" min="1" max="99" step="1" required>
                                        </div>
                                        <div class="separator"></div>
                                        <div class="item flex-sm-grow-1">
                                            <input id="max" type="number" name="maximum_delivery_time" value="{{ old('maximum_delivery_time', $pickupMax) }}"
                                                   class="form-control h--45px border-0" placeholder="{{ translate('Max') }}: 30" min="1" max="99" step="1" required>
                                        </div>
                                        <div class="separator"></div>
                                        <div class="item flex-shrink-0">
                                            <select name="delivery_time_type" class="custom-select border-0" required>
                                                <option value="min" {{ $pickupUnit == 'min' ? 'selected' : '' }}>{{ translate('messages.minutes') }}</option>
                                                <option value="hours" {{ $pickupUnit == 'hours' ? 'selected' : '' }}>{{ translate('messages.hours') }}</option>
                                                <option value="days" {{ $pickupUnit == 'days' ? 'selected' : '' }}>{{ translate('messages.days') }}</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="tps-field form-group mb-0 pickup-zone-tag">
                                    <label class="tps-field__label" for="pickup_zones">
                                        {{ translate('Pickup zone') }}
                                        <span data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('messages.Select zones from where customer can choose their pickup locations for trip booking') }}">
                                            <i class="tio-info text-muted"></i>
                                        </span>
                                    </label>
                                    <select name="pickup_zones[]" id="pickup_zones" class="form-control multiple-select2" multiple="multiple">
                                        @foreach ($zones as $zone)
                                            <option value="{{ $zone->id }}" {{ in_array($zone->id, $pickupZoneIds) ? 'selected' : '' }}>{{ $zone->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @foreach (['driver', 'self'] as $flow)
                <div class="mb-3">
                    @include('rental::shared._flow-card', [
                        'flow' => $flow,
                        'status' => $rentalOptions[$flow]['status'],
                        'types' => $rentalOptions[$flow]['types'],
                        'allowedTypes' => $rentalOptions[$flow]['platform_types'],
                        'flowAllowed' => (bool) $rentalOptions[$flow]['platform_status'],
                    ])
                </div>
            @endforeach

            <div class="tps-card rental-flow-card mb-3" id="rental_trip_limits_section">
                <div class="tps-card__head align-items-center flex-wrap">
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('messages.Central duration & distance control') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('messages.Apply common rental duration and distance limits across all vehicles.') }}</p>
                    </div>
                    <div class="tps-card__aside ml-auto" style="width: 315px; max-width: 100%;">
                        <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control mb-0" for="trip_limits_status">
                            <span class="pr-1 d-flex align-items-center switch--label">
                                <span class="line--limit-1">{{ translate('messages.Status') }}</span>
                            </span>
                            <input type="hidden" name="trip_limits[status]" value="0">
                            <input type="checkbox" class="toggle-switch-input rental-flow-status" value="1" name="trip_limits[status]" id="trip_limits_status" {{ $limits['status'] ? 'checked' : '' }}>
                            <span class="toggle-switch-label text">
                                <span class="toggle-switch-indicator"></span>
                            </span>
                        </label>
                    </div>
                </div>
                <div class="tps-card__body rental-flow-body" @unless ($limits['status']) style="display: none;" @endunless>
                    <div class="row g-3">
                        @foreach ([
                            'duration' => [translate('messages.Minimum & maximum rental duration'), translate('messages.Hour')],
                            'distance' => [translate('messages.Minimum & maximum rental distance'), $distanceUnitLabel],
                        ] as $limit => [$label, $unit])
                            <div class="col-md-6">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="trip_limits_min_{{ $limit }}">{{ $label }}</label>
                                    <div class="custom-group-btn border">
                                        <div class="item flex-sm-grow-1">
                                            <input type="number" id="trip_limits_min_{{ $limit }}" name="trip_limits[min_{{ $limit }}]" class="form-control h--45px border-0"
                                                   placeholder="{{ translate('Min') }}: {{ $limit === 'duration' ? 2 : 20 }}" min="0" step="0.01"
                                                   value="{{ old("trip_limits.min_{$limit}", $limits["min_{$limit}"]) }}">
                                        </div>
                                        <div class="separator"></div>
                                        <div class="item flex-sm-grow-1">
                                            <input type="number" name="trip_limits[max_{{ $limit }}]" class="form-control h--45px border-0"
                                                   placeholder="{{ translate('Max') }}: {{ $limit === 'duration' ? 10 : 30 }}" min="0" step="0.01"
                                                   value="{{ old("trip_limits.max_{$limit}", $limits["max_{$limit}"]) }}">
                                        </div>
                                        <div class="item flex-shrink-0 bg--secondary d-flex align-items-center px-3">{{ $unit }}</div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="mb-3">
                @include('admin-views.business-settings.landing-page-settings.partial._meta_data', ['submit' => false])
            </div>

            <div class="btn--container justify-content-end mb-3">
                <button type="reset" class="btn btn--reset min-w-120px">{{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px">{{ translate('messages.Save') }}</button>
            </div>
        </form>

        {{-- Hidden while the vendor keeps every store on the common hours (store-specific hours off). --}}
        @if (!config('module.'.$store->module->module_type)['always_open'] && $canEditHours)
            <div class="tps-card">
                <div class="tps-card__head">
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Opening hours') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('Set the time when provider is active to show in app and website') }}</p>
                    </div>
                </div>
                <div class="tps-card__body" id="schedule">
                    @include('vendor-views.business-settings.partials._schedule')
                </div>
            </div>
        @elseif (!config('module.'.$store->module->module_type)['always_open'])
            {{-- The vendor keeps every store on the common hours, set at the Business level. Show
                 them read-only so the hours don't look missing, with the way to change them. --}}
            <div class="tps-card">
                <div class="tps-card__head flex-wrap">
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Opening hours') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('messages.This provider uses your business opening hours. Change them in Business settings.') }}</p>
                    </div>
                    @if (auth('vendor')->check())
                        <a href="{{ route('vendor.business.settings.index') }}" class="btn btn-outline-primary btn-sm ml-auto">
                            <i class="tio-settings-outlined"></i> {{ translate('messages.Business settings') }}
                        </a>
                    @endif
                </div>
                <div class="tps-card__body">
                    @include('vendor-views.business-settings.partials._schedule', ['readonly' => true])
                </div>
            </div>
        @endif

        <div class="modal fade" id="add-schedule-modal" tabindex="-1" role="dialog" aria-labelledby="add-schedule-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <form class="modal-content sts-modal" id="add-schedule" action="javascript:" method="post">
                    @csrf
                    <input type="hidden" name="day" id="day_id_input">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-time"></i></span>
                        <div class="tps-card__titles">
                            <h3 class="tps-card__title" id="add-schedule-title">{{ translate('Add opening hours') }}</h3>
                            <p class="tps-card__subtitle" id="add-schedule-day"></p>
                        </div>
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ translate('Cancel') }}">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="schedule_start_time">{{ translate('messages.Start time') }}</label>
                                    <input type="time" id="schedule_start_time" class="form-control" name="start_time" required>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="schedule_end_time">{{ translate('messages.End time') }}</label>
                                    <input type="time" id="schedule_end_time" class="form-control" name="end_time" required>
                                </div>
                            </div>
                        </div>
                        <span class="tps-field__hint">{{ translate('Time slots on the same day cannot overlap.') }}</span>
                    </div>
                    <div class="tps-card__foot">
                        <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('Cancel') }}</button>
                        <button type="submit" class="btn btn--primary"><i class="tio-add"></i> {{ translate('Add hours') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('script_2')
    @include('rental::shared._flow-card-script')
    <script>
        "use strict";
        // The same handlers as the store setup page (vendor-views/business-settings/restaurant-index).
        $(document).on('click', '.restaurant-open-status', function (event) {
            event.preventDefault();
            Swal.fire({
                title: '{{ translate('messages.Are you sure?') }}',
                text: '{{ $store->active ? translate('messages.You want to temporarily close this').translate('Provider') : translate('messages.You want to open this').translate('Provider') }}',
                type: 'warning',
                showCancelButton: true,
                cancelButtonColor: 'default',
                confirmButtonColor: '#00868F',
                cancelButtonText: '{{ translate('messages.No') }}',
                confirmButtonText: '{{ translate('messages.Yes') }}',
                reverseButtons: true
            }).then((result) => {
                if (!result.value) {
                    return;
                }
                $.get({
                    url: '{{ route('vendor.business-settings.update-active-status') }}',
                    beforeSend: () => $('#loading').show(),
                    success: (data) => toastr.success(data.message),
                    complete: () => location.reload(),
                });
            });
        });

        $(document).on('change', '#gst_status', function () {
            $('#gst').prop('readonly', !this.checked).prop('required', this.checked);
        });

        $(document).on('click', '.delete-schedule', function () {
            let route = $(this).data('url');
            Swal.fire({
                title: '{{ translate('Want to delete this schedule?') }}',
                text: '{{ translate('If you select yes, the time schedule will be deleted.') }}',
                type: 'warning',
                showCancelButton: true,
                cancelButtonColor: 'default',
                confirmButtonColor: '#00868F',
                cancelButtonText: '{{ translate('messages.No') }}',
                confirmButtonText: '{{ translate('messages.Yes') }}',
                reverseButtons: true
            }).then((result) => {
                if (!result.value) {
                    return;
                }
                $.get({
                    url: route,
                    beforeSend: () => $('#loading').show(),
                    success: function (data) {
                        if (data.errors) {
                            data.errors.forEach((error) => toastr.error(error.message, { CloseButton: true, ProgressBar: true }));
                            return;
                        }
                        $('#schedule').html(data.view);
                        toastr.success('{{ translate('Deleted successfully') }}', { CloseButton: true, ProgressBar: true });
                    },
                    error: () => toastr.error('{{ translate('No data found') }}', { CloseButton: true, ProgressBar: true }),
                    complete: () => $('#loading').hide(),
                });
            });
        });

        $('#add-schedule-modal').on('show.bs.modal', function (event) {
            let button = $(event.relatedTarget);
            document.getElementById('add-schedule').reset();
            $('#add-schedule-day').text(button.data('day'));
            $('#day_id_input').val(button.data('dayid'));
        });

        $('#add-schedule').on('submit', function (event) {
            event.preventDefault();
            $.post({
                url: '{{ route('vendor.business-settings.add-schedule') }}',
                data: new FormData(this),
                cache: false,
                contentType: false,
                processData: false,
                beforeSend: () => $('#loading').show(),
                success: function (data) {
                    if (data.errors) {
                        data.errors.forEach((error) => toastr.error(error.message, { CloseButton: true, ProgressBar: true }));
                        return;
                    }
                    $('#schedule').html(data.view);
                    $('#add-schedule-modal').modal('hide');
                    toastr.success('{{ translate('Added successfully') }}', { CloseButton: true, ProgressBar: true });
                },
                error: (xhr) => toastr.error(xhr.responseText, { CloseButton: true, ProgressBar: true }),
                complete: () => $('#loading').hide(),
            });
        });
    </script>
@endpush
