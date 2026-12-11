@extends('layouts.vendor.app')

@section('title', translate('Add new store'))

{{--
    The vendor's Add New Store (multi-store plan, Phase 5), in the admin's Add store design
    (admin-views/vendor/index: tps cards + store-form.css) so both panels build a store the same
    way. Vendor-only differences: no vendor picker (the store is the signed-in vendor's), the
    business type is chosen here and follows the zone, the time label and the pickup zones follow
    the business type, and Proceed leads to the plan step (StoreController::store holds the form
    until a plan is picked). Data: StoreController::formData().
--}}

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/store-form.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/store-form.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps stf">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/store.png') }}" alt="">
                </span>
                <span>{{ translate('messages.Add new store') }}</span>
            </h1>
        </div>

        <form id="business-store-form" class="row g-3" method="post" action="{{ route('vendor.business.stores.store') }}"
            enctype="multipart/form-data">
            @csrf

            <div class="col-lg-7">
                <div class="tps-card stf-fill">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-shop-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Basic information') }}</h2>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="tps-group">
                            @if ($languages)
                                <div class="js-nav-scroller hs-nav-scroller-horizontal stf-lang-tabs">
                                    <ul class="nav nav-tabs border-0">
                                        <li class="nav-item">
                                            <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                                        </li>
                                        @foreach ($languages as $lang)
                                            <li class="nav-item">
                                                <a class="nav-link lang_link" href="#" id="{{ $lang['code'] }}-link">{{ $lang['label'] }}</a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="lang_form" id="default-form">
                                <input type="hidden" name="lang[]" value="default">
                                <div class="tps-field error-wrapper mb-3">
                                    <label class="tps-field__label" for="default_name">
                                        {{ translate('messages.Business name') }} ({{ translate('messages.Default') }})
                                        <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                            data-original-title="{{ translate('messages.Required.') }}">*</span>
                                    </label>
                                    <input type="text" name="name[]" id="default_name" class="form-control" maxlength="191"
                                        placeholder="{{ translate('Business name') }}" value="{{ $store?->getRawOriginal('name') }}" required>
                                </div>
                                <div class="tps-field error-wrapper">
                                    <label class="tps-field__label" for="address">
                                        {{ translate('messages.Business address') }} ({{ translate('Default') }})
                                        <span class="tps-req">*</span>
                                        <span data-toggle="tooltip" data-placement="right"
                                            data-original-title="{{ translate('Add your store’s official address for accurate location and delivery.') }}"><i class="tio-info text-muted"></i></span>
                                    </label>
                                    <textarea required id="address" name="address[]" rows="3" maxlength="1000"
                                        placeholder="{{ translate('messages.Business address') }}" class="form-control min-h-90px">{{ $store?->getRawOriginal('address') }}</textarea>
                                </div>
                            </div>
                            @foreach ($languages as $lang)
                                <div class="d-none lang_form" id="{{ $lang['code'] }}-form">
                                    <input type="hidden" name="lang[]" value="{{ $lang['code'] }}">
                                    <div class="tps-field error-wrapper mb-3">
                                        <label class="tps-field__label" for="{{ $lang['code'] }}_name">
                                            {{ translate('messages.Business name') }} ({{ strtoupper($lang['code']) }})
                                            <span class="tps-opt">({{ translate('Optional') }})</span>
                                        </label>
                                        <input type="text" name="name[]" id="{{ $lang['code'] }}_name" class="form-control" maxlength="191"
                                            placeholder="{{ translate('Business name') }}" value="{{ $lang['name'] }}">
                                    </div>
                                    <div class="tps-field error-wrapper">
                                        <label class="tps-field__label" for="{{ $lang['code'] }}_address">
                                            {{ translate('messages.Business address') }} ({{ strtoupper($lang['code']) }})
                                            <span class="tps-opt">({{ translate('Optional') }})</span>
                                        </label>
                                        <textarea name="address[]" id="{{ $lang['code'] }}_address" rows="3" maxlength="1000"
                                            placeholder="{{ translate('messages.Business address') }}" class="form-control min-h-90px">{{ $lang['address'] }}</textarea>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="tps-group">
                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <div class="tps-field error-wrapper">
                                        <label class="tps-field__label" for="choice_zones">
                                            {{ translate('messages.Business zone') }}
                                            <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('messages.Required.') }}">*</span>
                                            <span data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('messages.Select zone for map') }}"><i class="tio-info text-muted"></i></span>
                                        </label>
                                        <select name="zone_id" id="choice_zones" required class="form-control js-select2-custom"
                                            data-placeholder="{{ translate('Select zone') }}">
                                            <option value="" disabled {{ $store ? '' : 'selected' }}>{{ translate('Select zone') }}</option>
                                            @foreach ($zones as $zone)
                                                <option value="{{ $zone->id }}" @selected((string) $store?->zone_id === (string) $zone->id)>{{ $zone->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="tps-field error-wrapper">
                                        <label class="tps-field__label" for="module_id">
                                            {{ translate('Business type') }} <span class="tps-req">*</span>
                                        </label>
                                        @if ($store)
                                            <input type="text" class="form-control" value="{{ $store->module?->module_name }}" disabled>
                                        @else
                                            {{-- Filled from the zone: only the business types that zone is
                                                 connected to can be opened there. --}}
                                            <select name="module_id" id="module_id" class="form-control js-select2-custom" required
                                                data-placeholder="{{ translate('Select from dropdown') }}" @disabled($modules->isEmpty())>
                                                <option value="" disabled selected>{{ translate('Select a business zone first') }}</option>
                                                @foreach ($modules as $module)
                                                    <option value="{{ $module->id }}" data-type="{{ $module->module_type }}">{{ $module->module_name }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="tps-field">
                                        <label class="tps-field__label" for="minimum_delivery_time">
                                            <span id="biz-time-label">{{ $timeLabel }}</span>
                                            <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('messages.Required.') }}">*</span>
                                        </label>
                                        <div class="stf-duration floating--date-inner">
                                            <div class="stf-duration__item error-wrapper">
                                                <span class="stf-duration__tag">{{ translate('Min') }}</span>
                                                <input id="minimum_delivery_time" type="number" name="minimum_delivery_time"
                                                    class="form-control" min="1" placeholder="30" required value="{{ $minTime }}">
                                            </div>
                                            <div class="stf-duration__item error-wrapper">
                                                <span class="stf-duration__tag">{{ translate('Max') }}</span>
                                                <input id="maximum_delivery_time" type="number" name="maximum_delivery_time"
                                                    class="form-control" min="1" placeholder="60" required value="{{ $maxTime }}">
                                            </div>
                                            <div class="stf-duration__item stf-duration__unit">
                                                <select name="delivery_time_type" id="delivery_time_type" class="custom-select"
                                                    aria-label="{{ $timeLabel }}">
                                                    <option value="min" @selected($timeType === 'min')>{{ translate('messages.minutes') }}</option>
                                                    <option value="hours" @selected($timeType === 'hours')>{{ translate('messages.hours') }}</option>
                                                    <option value="days" @selected($timeType === 'days')>{{ translate('messages.days') }}</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                {{-- Rental only, as on the admin's Add provider: the zones a customer can pick the
                                     vehicle up from. Hidden and disabled (so not sent) for any other type. --}}
                                <div class="col-sm-6" id="biz-pickup-zones" @if (! $isRental) hidden @endif>
                                    <div class="tps-field error-wrapper">
                                        <label class="tps-field__label" for="pickup_zones">
                                            {{ translate('Pickup zone') }} <span class="tps-req">*</span>
                                            <span data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('messages.Select zones from where customer can choose their pickup locations for trip booking') }}"><i class="tio-info text-muted"></i></span>
                                        </label>
                                        <select name="pickup_zones[]" id="pickup_zones" class="form-control js-select2-custom" multiple
                                            data-placeholder="{{ translate('Select pickup zone') }}" @disabled(! $isRental)>
                                            @foreach ($zones as $zone)
                                                <option value="{{ $zone->id }}" @selected(in_array($zone->id, $pickupZoneIds, true))>{{ $zone->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="tps-card stf-fill">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-poi-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Set business location on map') }}</h2>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="stf-map map-for-vndor map_custom-controls position-relative">
                            <input id="pac-input" class="controls rounded initial-8"
                                title="{{ translate('Search your location') }}" type="text"
                                placeholder="{{ translate('Search') }}" />
                            <div id="map"></div>
                            <div class="d-flex bg-white align-items-center gap-1 laglng-controller">
                                <div id="latlng" class="d-flex">
                                    <input type="text" id="latitude" name="latitude"
                                        class="border-0 p-0 m-0 text-center outline-0"
                                        placeholder="{{ translate('messages.Ex') }}: -94.22213"
                                        value="{{ $store?->latitude }}" readonly>
                                    <span class="text-gray1">|</span>
                                    <input type="text" name="longitude"
                                        class="border-0 p-0 m-0 text-center outline-0"
                                        placeholder="{{ translate('messages.Ex') }}: 103.344322" id="longitude"
                                        value="{{ $store?->longitude }}" readonly>
                                </div>
                            </div>
                            <div id="outOfZone"
                                class="map-alert bg-dark d-flex align-items-center rounded-8 py-2 px-2 fs-12 text-white mb-2">
                                <img src="{{ asset('public/assets/admin/img/icons/warning-cus.png') }}" alt="">
                                {{ translate('Please place the marker inside the available zones.') }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-image"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Business logo & covers') }}</h2>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="stf-media">
                            @foreach ([
                                ['name' => 'logo', 'id' => 'store_logo_input', 'ratio' => 'ratio-1', 'ratio_label' => '1:1', 'label' => translate('Business logo'), 'src' => $store?->logo_full_url],
                                ['name' => 'cover_photo', 'id' => 'store_cover_input', 'ratio' => 'ratio-3-1', 'ratio_label' => '3:1', 'label' => translate('Business cover'), 'src' => $store?->cover_photo_full_url],
                            ] as $upload)
                                <div class="stf-media__item error-wrapper">
                                    <div class="upload-file_custom {{ $upload['ratio'] }} h-100px">
                                        <input type="file" name="{{ $upload['name'] }}" id="{{ $upload['id'] }}"
                                            class="upload-file__input single_file_input"
                                            accept=".webp, .jpg, .jpeg, .png, .gif" @required(! $store)>
                                        <label for="{{ $upload['id'] }}" class="upload-file__wrapper w-100 h-100 m-0">
                                            <div class="upload-file-textbox text-center">
                                                <img width="22" class="svg"
                                                    src="{{ asset('public/assets/admin/img/document-upload.svg') }}" alt="">
                                                <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                                    <span class="theme-clr">{{ translate('Add image') }}</span>
                                                </h6>
                                            </div>
                                            <img class="upload-file-img" loading="lazy" src="{{ $upload['src'] }}" data-default-src="{{ $upload['src'] }}" alt=""
                                                @if (! $upload['src']) style="display: none;" @endif>
                                        </label>
                                        <div class="overlay">
                                            <div class="d-flex gap-1 justify-content-center align-items-center h-100">
                                                <button type="button" class="btn btn-outline-info icon-btn view_btn">
                                                    <i class="tio-invisible"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-info icon-btn edit_btn">
                                                    <i class="tio-edit"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="stf-media__text">
                                        <p class="stf-media__label">{{ $upload['label'] }} <span class="tps-req">*</span></p>
                                        <p class="stf-media__hint">{{ translate('Ratio') }} ({{ $upload['ratio_label'] }})</p>
                                        <p class="stf-media__hint">JPG, JPEG, PNG, GIF, WEBP · {{ translate('Maximum size') }}: {{ MAX_FILE_SIZE }} MB</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-user-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Business contact') }}</h2>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="tps-field error-wrapper">
                                    <label class="tps-field__label" for="email">
                                        {{ translate('Business email') }} <span class="tps-req">*</span>
                                    </label>
                                    <input type="email" id="email" name="email" class="form-control" autocomplete="off"
                                        placeholder="{{ translate('messages.Ex') }}: ex@example.com"
                                        value="{{ $store?->email }}" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="tps-field error-wrapper">
                                    <label class="tps-field__label" for="phone">
                                        {{ translate('Business phone') }} <span class="tps-req">*</span>
                                    </label>
                                    <input type="tel" id="phone" name="phone" class="form-control"
                                        placeholder="{{ translate('messages.Ex') }}: 017********"
                                        value="{{ $store?->phone }}" required>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-receipt-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Business TIN') }}</h2>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-md-8 col-xxl-9">
                                <div class="row g-3">
                                    <div class="col-sm-6">
                                        <div class="tps-field error-wrapper">
                                            <label class="tps-field__label" for="tin">{{ translate('Taxpayer identification Number(TIN)') }} <span class="tps-req">*</span></label>
                                            <input type="text" id="tin" name="tin" class="form-control" value="{{ $store?->tin }}"
                                                placeholder="{{ translate('Type your taxpayer identification Number(TIN)') }}" @required(! $store)>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="tps-field error-wrapper">
                                            <label class="tps-field__label" for="tin_expire_date">{{ translate('Expire date') }} <span class="tps-req">*</span></label>
                                            <input type="date" id="tin_expire_date" name="tin_expire_date" class="form-control" min="{{ date('Y-m-d') }}"
                                                value="{{ $store?->tin_expire_date }}" @required(! $store)>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 col-xxl-3">
                                <div class="stf-doc single-document-uploaderwrap">
                                    <p class="stf-media__label">{{ translate('TIN certificate') }}</p>
                                    <p class="stf-media__hint mb-3">PDF, DOC, JPG, PNG · {{ translate('Maximum size') }}: 2 MB</p>
                                    <div class="form-group max-w-280 mx-auto mb-0 error-wrapper position-relative">
                                        <button type="button" id="doc_edit_btn"
                                            class="w-30px h-30 rounded d-flex align-items-center justify-content-center btn--primary btn px-3 icon-btn position-absolute edit__icon-fortin">
                                            <i class="tio-edit"></i>
                                        </button>
                                        <div id="file-assets"
                                            data-picture-icon="{{ asset('public/assets/admin/img/picture.svg') }}"
                                            data-document-icon="{{ asset('public/assets/admin/img/document.svg') }}"
                                            data-blank-thumbnail="{{ asset('public/assets/admin/img/picture.svg') }}">
                                        </div>
                                        <div class="d-flex justify-content-center" id="pdf-container">
                                            <div class="document-upload-wrapper" id="doc-upload-wrapper">
                                                <input type="file" name="tin_certificate_image" class="document_input"
                                                    accept=".doc, .pdf, .jpg, .png, .jpeg" data-max-size="2mb">
                                                <div class="textbox">
                                                    <img width="40" height="40" class="svg"
                                                        src="{{ asset('public/assets/admin/img/doc-uploaded.png') }}" alt="">
                                                    <p class="fs-12 mb-0 px-1 text-center">
                                                        {{ translate('messages.Select a file or') }} <span
                                                            class="font-semibold">{{ translate('Drag & drop') }}</span>
                                                        {{ translate('messages.Here.') }}</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 tps-actions--sticky">
                <div class="tps-card">
                    <div class="tps-card__foot">
                        <span class="tps-foot-note">{{ translate('Fields marked with * are required.') }}</span>
                        <button type="reset" id="reset_btn" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        {{-- Proceed, not Save: the store is created on the next step, once a plan is picked. --}}
                        <button type="submit" id="business-store-submit" class="btn btn--primary min-w-120px">{{ translate('Proceed') }} <i class="tio-arrow-forward"></i></button>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('script_2')
    @include('vendor-views.business.stores._map_scripts')
    <script src="{{ asset('public/assets/admin/js/file-preview/pdf.min.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/file-preview/pdf-worker.min.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/file-preview/add-multiple-document-upload.js') }}"></script>
    @include('admin-views.business-settings.partials.third-party-scripts')

    <script>
        "use strict";

        // Business type follows the zone, and the type decides the time label (delivery /
        // pickup / service) and whether the rental-only pickup zones are asked for. The
        // zone/type pair is checked again on save (AdminStoreAddRequest::placementErrors).
        $(function () {
            const zone = document.getElementById('choice_zones');
            const modules = document.getElementById('module_id');
            if (! zone || ! modules) return;

            const timeLabels = @json($timeLabels);
            const pickup = document.getElementById('biz-pickup-zones');
            const pickupSelect = document.getElementById('pickup_zones');
            const text = {
                pickZone: @json(translate('Select a business zone first')),
                choose: @json(translate('Select from dropdown')),
                none: @json(translate('This zone is not connected to any business type')),
            };

            const applyType = () => {
                const type = modules.selectedOptions[0]?.dataset.type || '';
                document.getElementById('biz-time-label').textContent = timeLabels[type] || timeLabels.default;

                const isRental = type === 'rental';
                pickup.hidden = ! isRental;
                pickupSelect.disabled = ! isRental;
                $(pickupSelect).trigger('change.select2');
            };

            const render = (rows, placeholder) => {
                modules.innerHTML = '';
                modules.add(new Option(placeholder, '', true, true));
                modules.options[0].disabled = true;
                rows.forEach(row => {
                    const option = new Option(row.name, row.id);
                    option.dataset.type = row.type;
                    modules.add(option);
                });
                $(modules).prop('disabled', rows.length === 0).trigger('change');
            };

            const load = async () => {
                if (! zone.value) {
                    render([], text.pickZone);
                    return;
                }

                try {
                    const response = await fetch(@json(route('vendor.business.stores.modules')) + '?zone_id=' + encodeURIComponent(zone.value),
                        { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    const rows = await response.json();
                    render(rows, rows.length ? text.choose : text.none);
                } catch {
                    render([], text.pickZone);
                    toastr.error(@json(translate('messages.Something went wrong')));
                }
            };

            // Through jQuery so the map script's $('#choice_zones').trigger('change') is caught too.
            $(zone).on('change', load);
            $(modules).on('change', applyType);

            $(zone.form).on('reset', function () {
                setTimeout(function () {
                    $('#latitude, #longitude').val('');
                    if (typeof zonePolygon !== 'undefined' && zonePolygon) {
                        zonePolygon.setMap(null);
                    }
                    $(zone).trigger('change.select2');
                    $(pickupSelect).val(null).trigger('change.select2');
                    load();
                });
            });
        });

        // Step one holds the form and opens the plan step; nothing is created yet.
        $(document).on('submit', '#business-store-form', function (e) {
            e.preventDefault();
            const button = $('#business-store-submit').prop('disabled', true);
            $('#loading').show();
            $.ajax({
                url: this.action,
                method: 'POST',
                data: new FormData(this),
                processData: false,
                contentType: false,
                success: function (data) {
                    if (data.errors) {
                        data.errors.forEach(error => toastr.error(error.message));
                        button.prop('disabled', false);
                        $('#loading').hide();
                        return;
                    }
                    if (data.message) toastr.success(data.message);
                    location.href = data.redirect;
                },
                error: function () {
                    toastr.error(@json(translate('messages.Something went wrong')));
                    button.prop('disabled', false);
                    $('#loading').hide();
                },
            });
        });
    </script>
@endpush
