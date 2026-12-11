@extends('layouts.admin.app')

@section('title', translate('messages.Add store name'))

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

        @php($language = \App\CentralLogics\Helpers::get_business_settings('language'))
        @php($admin_zone_id = auth('admin')?->user()?->zone_id)
        <form class="validate-form global-ajax-form row g-3" method="post"
            action="{{ isset($fixedVendor) ? route('admin.users.vendor.add-store.submit', $fixedVendor->id) : route('admin.store.store') }}"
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
                        @if ($language)
                            <div class="tps-group">
                                <div class="js-nav-scroller hs-nav-scroller-horizontal stf-lang-tabs">
                                    <ul class="nav nav-tabs border-0">
                                        <li class="nav-item">
                                            <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                                        </li>
                                        @foreach ($language as $lang)
                                            <li class="nav-item">
                                                <a class="nav-link lang_link" href="#"
                                                    id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>

                                <div class="lang_form" id="default-form">
                                    <input type="hidden" name="lang[]" value="default">
                                    <div class="tps-field error-wrapper mb-3">
                                        <label class="tps-field__label text-capitalize" for="default_name">
                                            {{ translate('messages.Business name') }} ({{ translate('messages.Default') }})
                                            <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('messages.Required.') }}">*</span>
                                        </label>
                                        <input type="text" name="name[]" id="default_name" class="form-control" maxlength="191"
                                            placeholder="{{ translate('Business name') }}" required>
                                    </div>
                                    <div class="tps-field error-wrapper">
                                        <label class="tps-field__label text-capitalize" for="address">
                                            {{ translate('messages.Business address') }} ({{ translate('Default') }})
                                            <span class="tps-req">*</span>
                                            <span data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('Add your store’s official address for accurate location and delivery.') }}"><i class="tio-info text-muted"></i></span>
                                        </label>
                                        <textarea required id="address" name="address[]" rows="3" maxlength="1000"
                                            placeholder="{{ translate('messages.Business address') }}" class="form-control min-h-90px"></textarea>
                                    </div>
                                </div>
                                @foreach ($language as $lang)
                                    <div class="d-none lang_form" id="{{ $lang }}-form">
                                        <input type="hidden" name="lang[]" value="{{ $lang }}">
                                        <div class="tps-field error-wrapper mb-3">
                                            <label class="tps-field__label text-capitalize" for="{{ $lang }}_name">
                                                {{ translate('messages.Business name') }} ({{ strtoupper($lang) }})
                                                <span class="tps-opt">({{ translate('Optional') }})</span>
                                            </label>
                                            <input type="text" name="name[]" id="{{ $lang }}_name" class="form-control" maxlength="191"
                                                placeholder="{{ translate('Business name') }}">
                                        </div>
                                        <div class="tps-field error-wrapper">
                                            <label class="tps-field__label text-capitalize" for="{{ $lang }}_address">
                                                {{ translate('messages.Business address') }} ({{ strtoupper($lang) }})
                                                <span class="tps-opt">({{ translate('Optional') }})</span>
                                            </label>
                                            <textarea name="address[]" id="{{ $lang }}_address" rows="3" maxlength="1000"
                                                placeholder="{{ translate('messages.Business address') }}" class="form-control min-h-90px"></textarea>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <div class="tps-group">
                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <div class="tps-field error-wrapper">
                                        <label class="tps-field__label text-capitalize" for="choice_zones">
                                            {{ translate('messages.Business zone') }}
                                            <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('messages.Required.') }}">*</span>
                                            <span data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('messages.Select zone for map') }}"><i class="tio-info text-muted"></i></span>
                                        </label>
                                        <select name="zone_id" id="choice_zones" required class="form-control js-select2-custom"
                                            data-placeholder="{{ translate('Select zone') }}">
                                            <option value="" selected disabled>{{ translate('Select zone') }}</option>
                                            @foreach (\App\CentralLogics\Helpers::zones_dropdown(activeOnly: true) as $zone)
                                                @if ($admin_zone_id)
                                                    @if ($admin_zone_id == $zone->id)
                                                        <option value="{{ $zone->id }}" selected>{{ $zone->name }}</option>
                                                    @endif
                                                @else
                                                    <option value="{{ $zone->id }}" @selected(old('zone_id') == $zone->id)>{{ $zone->name }}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="tps-field">
                                        <label class="tps-field__label text-capitalize" for="minimum_delivery_time">
                                            <span id="store-time-label">{{ translate('Approximate delivery time') }}</span>
                                            <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('messages.Required.') }}">*</span>
                                        </label>
                                        <div class="stf-duration floating--date-inner">
                                            <div class="stf-duration__item error-wrapper">
                                                <span class="stf-duration__tag">{{ translate('Min') }}</span>
                                                <input id="minimum_delivery_time" type="number" name="minimum_delivery_time"
                                                    class="form-control" min="0" placeholder="30"
                                                    required value="{{ old('minimum_delivery_time') }}">
                                            </div>
                                            <div class="stf-duration__item error-wrapper">
                                                <span class="stf-duration__tag">{{ translate('Max') }}</span>
                                                <input id="maximum_delivery_time" type="number" name="maximum_delivery_time"
                                                    class="form-control" min="0" placeholder="60"
                                                    required value="{{ old('maximum_delivery_time') }}">
                                            </div>
                                            <div class="stf-duration__item stf-duration__unit">
                                                <select name="delivery_time_type" id="delivery_time_type" class="custom-select"
                                                    aria-label="{{ translate('Approximate delivery time') }}">
                                                    <option value="min" @selected(old('delivery_time_type') == 'min')>{{ translate('messages.minutes') }}</option>
                                                    <option value="hours" @selected(old('delivery_time_type') == 'hours')>{{ translate('messages.hours') }}</option>
                                                    <option value="days" @selected(old('delivery_time_type') == 'days')>{{ translate('messages.days') }}</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @if (isset($fixedVendor))
                                    {{-- Rental only, as on the admin's Add provider: the zones a customer can pick the
                                         vehicle up from. Hidden and disabled (so not sent) for any other business type. --}}
                                    <div class="col-12" id="store-pickup-zones" hidden>
                                        <div class="tps-field error-wrapper">
                                            <label class="tps-field__label" for="pickup_zones">
                                                {{ translate('Pickup zone') }}
                                                <span class="tps-req" data-toggle="tooltip" data-placement="right"
                                                    data-original-title="{{ translate('messages.Required.') }}">*</span>
                                                <span data-toggle="tooltip" data-placement="right"
                                                    data-original-title="{{ translate('messages.Select zones from where customer can choose their pickup locations for trip booking') }}"><i class="tio-info text-muted"></i></span>
                                            </label>
                                            <select name="pickup_zones[]" id="pickup_zones" class="form-control js-select2-custom" multiple
                                                data-placeholder="{{ translate('Select pickup zone') }}" disabled>
                                                @foreach ($pickupZones as $zone)
                                                    <option value="{{ $zone->id }}" @selected(in_array($zone->id, old('pickup_zones', [])))>{{ $zone->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                @endif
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
                                        value="{{ old('latitude') }}" readonly>
                                    <span class="text-gray1">|</span>
                                    <input type="text" name="longitude"
                                        class="border-0 p-0 m-0 text-center outline-0"
                                        placeholder="{{ translate('messages.Ex') }}: 103.344322" id="longitude"
                                        value="{{ old('longitude') }}" readonly>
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
                            <div class="stf-media__item error-wrapper">
                                <div class="upload-file_custom ratio-1 h-100px">
                                    <input type="file" name="logo" id="store_logo_input"
                                        class="upload-file__input single_file_input"
                                        accept=".webp, .jpg, .jpeg, .png, .gif" required>
                                    <label for="store_logo_input" class="upload-file__wrapper w-100 h-100 m-0">
                                        <div class="upload-file-textbox text-center">
                                            <img width="22" class="svg"
                                                src="{{ asset('public/assets/admin/img/document-upload.svg') }}" alt="">
                                            <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                                <span class="theme-clr">{{ translate('Add image') }}</span>
                                            </h6>
                                        </div>
                                        <img class="upload-file-img" loading="lazy" src="" data-default-src="" alt=""
                                            style="display: none;">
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
                                    <p class="stf-media__label text-capitalize">{{ translate('Business logo') }} <span class="tps-req">*</span></p>
                                    <p class="stf-media__hint">{{ translate('Ratio') }} (1:1)</p>
                                    <p class="stf-media__hint">JPG, JPEG, PNG, GIF, WEBP · {{ translate('Maximum size') }}: {{ MAX_FILE_SIZE }} MB</p>
                                </div>
                            </div>
                            <div class="stf-media__item error-wrapper">
                                <div class="upload-file_custom ratio-3-1 h-100px">
                                    <input type="file" name="cover_photo" id="store_cover_input"
                                        class="upload-file__input single_file_input"
                                        accept=".webp, .jpg, .jpeg, .png, .gif" required>
                                    <label for="store_cover_input" class="upload-file__wrapper w-100 h-100 m-0">
                                        <div class="upload-file-textbox text-center">
                                            <img width="22" class="svg"
                                                src="{{ asset('public/assets/admin/img/document-upload.svg') }}" alt="">
                                            <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                                <span class="theme-clr">{{ translate('Add image') }}</span>
                                            </h6>
                                        </div>
                                        <img class="upload-file-img" loading="lazy" src="" data-default-src="" alt=""
                                            style="display: none;">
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
                                    <p class="stf-media__label text-capitalize">{{ translate('Business cover') }} <span class="tps-req">*</span></p>
                                    <p class="stf-media__hint">{{ translate('Ratio') }} (3:1)</p>
                                    <p class="stf-media__hint">JPG, JPEG, PNG, GIF, WEBP · {{ translate('Maximum size') }}: {{ MAX_FILE_SIZE }} MB</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{--
                Who owns the store and how customers reach it. A store belongs to an existing vendor
                (multi-store plan, decision #9): the vendor's own sign-in lives on the vendor's page, so
                this form no longer creates an owner account. Email and phone here are the store's
                business contact.

                $fixedVendor — set when opened from a vendor's page: the vendor is shown, not chosen, and
                               the module is picked here (store_module_id; a field named module_id would
                               switch the whole panel's module). Otherwise the store goes into the
                               panel's module.
                The business type picker is filled from the chosen zone over
                admin.users.vendor.store-modules, so it cannot offer a module the zone does not
                serve — AdminStoreAddRequest::placementErrors() refuses that pair. It starts
                disabled, because before a zone is chosen there is nothing it could truthfully
                list.

                admin-views.vendor.partials._store_owner_section is the same block in the old markup,
                still used by the Service module's provider form.
            --}}
            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-user-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Vendor & business contact') }}</h2>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-md-4 col-sm-6">
                                <div class="tps-field error-wrapper">
                                    <label class="tps-field__label text-capitalize" for="vendor_id">
                                        {{ translate('Vendor name') }} <span class="tps-req">*</span>
                                    </label>
                                    @if (isset($fixedVendor))
                                        <input type="text" class="form-control"
                                            value="{{ $fixedVendor->f_name }} {{ $fixedVendor->l_name }}" readonly>
                                        <input type="hidden" name="vendor_id" value="{{ $fixedVendor->id }}">
                                    @else
                                        <select name="vendor_id" id="vendor_id" class="form-control js-vendor-select"
                                            required data-placeholder="{{ translate('Select vendor') }}"
                                            data-url="{{ route('admin.users.vendor.dropdown') }}">
                                        </select>
                                        <p class="stf-media__hint mt-1 mb-0">
                                            {{ translate('Not listed?') }}
                                            <a href="{{ route('admin.users.vendor.add-new') }}"
                                                target="_blank">{{ translate('Add a new vendor') }}</a>
                                        </p>
                                    @endif
                                </div>
                            </div>
                            @if (isset($fixedVendor))
                                <div class="col-md-4 col-sm-6">
                                    <div class="tps-field error-wrapper">
                                        <label class="tps-field__label text-capitalize" for="store_module_id">
                                            {{ translate('Business type') }} <span class="tps-req">*</span>
                                        </label>
                                        <select name="store_module_id" id="store_module_id"
                                            class="form-control js-select2-custom" required disabled
                                            data-placeholder="{{ translate('Select from dropdown') }}">
                                            <option value="" selected disabled>{{ translate('Select a business zone first') }}</option>
                                        </select>
                                    </div>
                                </div>
                            @endif
                            <div class="col-md-4 col-sm-6">
                                <div class="tps-field error-wrapper">
                                    <label class="tps-field__label text-capitalize" for="email">
                                        {{ translate('Business email') }} <span class="tps-req">*</span>
                                    </label>
                                    <input type="email" id="email" name="email" class="form-control" autocomplete="off"
                                        placeholder="{{ translate('messages.Ex') }}: ex@example.com"
                                        value="{{ old('email') }}" required>
                                </div>
                            </div>
                            <div class="col-md-4 col-sm-6">
                                <div class="tps-field error-wrapper">
                                    <label class="tps-field__label text-capitalize" for="phone">
                                        {{ translate('Business phone') }} <span class="tps-req">*</span>
                                    </label>
                                    <input type="tel" id="phone" name="phone" class="form-control"
                                        placeholder="{{ translate('messages.Ex') }}: 017********"
                                        value="{{ old('phone') }}" required>
                                </div>
                            </div>
                        </div>
                        {{-- The form has no plan step and the column defaults to commission, so the
                             admin is told what they are creating and where it can be changed. --}}
                        <div class="tps-note tps-note--info mt-3">
                            <i class="tio-info-outined"></i>
                            <p>{{ translate('This store is created on commission. To put it on a subscription package instead, open the store and use its Business plan tab.') }}</p>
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
                                            <label class="tps-field__label text-capitalize" for="tin">{{ translate('Taxpayer identification Number(TIN)') }} <span class="tps-req">*</span></label>
                                            <input type="text" id="tin" name="tin" class="form-control"
                                                placeholder="{{ translate('Type your taxpayer identification Number(TIN)') }}" required>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="tps-field error-wrapper">
                                            <label class="tps-field__label text-capitalize" for="tin_expire_date">{{ translate('Expire date') }} <span class="tps-req">*</span></label>
                                            <input type="date" id="tin_expire_date" name="tin_expire_date" class="form-control" min="{{ date('Y-m-d') }}" required>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 col-xxl-3">
                                <div class="stf-doc single-document-uploaderwrap">
                                    <p class="stf-media__label text-capitalize">{{ translate('TIN certificate') }}</p>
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
                        <button type="submit" id="submitButton" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('script_2')
    @php($default_location = \App\CentralLogics\Helpers::get_business_settings('default_location') ?? '')

    <script>
        window.mapConfig = {
            defaultLocation: {!! json_encode($default_location) !!},
            oldLat: parseFloat("{{ old('latitude') }}"),
            oldLng: parseFloat("{{ old('longitude') }}"),
            oldZoneId: "{{ old('zone_id') }}",
            oldAddress: @json(old('address.0')),
            translations: {
                selectedLocation: "{{ translate('Selected location') }}",
                clickMap: "{{ translate('Click the map inside the red marked area to get Lat/Lng!!!') }}",
                selectZone: "{{ translate('Select zone from the dropdown') }}",
                geolocationError: "{{ translate('Error: your browser does not support geolocation.') }}",
                outOfZone: "{{ translate('messages.Out of coverage') }}",
            },
            urls: {
                zoneCoordinates: "{{ route('admin.zone.get-coordinates', ['id' => ':coordinatesZoneId']) }}",
                zoneGetZone: "{{ route('admin.zone.get-zone') }}",
            }
        };
    </script>

    <script src="{{ asset('public/assets/admin/js/file-preview/pdf.min.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/file-preview/pdf-worker.min.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/file-preview/add-multiple-document-upload.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/view-pages/map-functionality.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/map-functionality.js')) }}"></script>
    @include('partials._google-maps', ['callback' => 'initMap'])
    @include('admin-views.business-settings.partials.third-party-scripts')

    <script>
        "use strict";

        $('#reset_btn').on('click', function () {
            const $form = $(this.form);
            if (zonePolygon) {
                zonePolygon.setMap(null);
            }
            setTimeout(function () {
                $('#latitude, #longitude').val('');
                // A reset restores the markup's selected options, so js-select2-custom only needs
                // a redraw. The vendor picker's option is added by ajax, so it has to be cleared.
                $form.find('.js-vendor-select').val(null);
                $form.find('.js-select2-custom, .js-vendor-select').trigger('change');
            });
        });
    </script>
    {{-- Business type follows the zone. Before a zone is chosen the picker has nothing it could
         truthfully list, so it stays disabled; once one is chosen it offers only the modules that
         zone serves -- the same pair AdminStoreAddRequest::placementErrors() refuses on submit,
         which the form used to leave for the server to discover. --}}
    <script>
        (function () {
            'use strict';

            const zoneSelect = document.getElementById('choice_zones');
            const moduleSelect = document.getElementById('store_module_id');

            // The picker is only on the form opened from a vendor's page. Elsewhere the store goes
            // into the panel's own module and there is nothing to choose.
            if (!zoneSelect || !moduleSelect) {
                return;
            }

            const url = @json(route('admin.users.vendor.store-modules'));
            const text = {
                pickZone: @json(translate('Select a business zone first')),
                choose: @json(translate('Select from dropdown')),
                none: @json(translate('This zone is not connected to any business type')),
                failed: @json(translate('Could not load business types, please choose the zone again')),
            };

            // Kept so a refused submit comes back with the admin's choice still made.
            let preselect = @json(old('store_module_id'));

            function render(rows, placeholder, enabled) {
                moduleSelect.innerHTML = '';

                const first = document.createElement('option');
                first.value = '';
                first.disabled = true;
                first.selected = true;
                first.textContent = placeholder;
                moduleSelect.appendChild(first);

                rows.forEach(function (row) {
                    const option = document.createElement('option');
                    option.value = row.id;
                    option.textContent = row.name;
                    option.dataset.type = row.type;
                    option.selected = preselect !== null && String(preselect) === String(row.id);
                    moduleSelect.appendChild(option);
                });

                // prop() rather than the DOM attribute, and a change after it: that is how the
                // rest of this panel drives a js-select2-custom control's state.
                $(moduleSelect).prop('disabled', !enabled).trigger('change');
            }

            function load(zoneId) {
                if (!zoneId) {
                    render([], text.pickZone, false);
                    return;
                }

                fetch(url + '?zone_id=' + encodeURIComponent(zoneId), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    credentials: 'same-origin'
                })
                    .then(function (response) {
                        return response.ok ? response.json() : Promise.reject(response.status);
                    })
                    .then(function (rows) {
                        render(rows, rows.length ? text.choose : text.none, rows.length > 0);
                    })
                    .catch(function () {
                        render([], text.failed, false);
                    });
            }

            // The business type decides the time label and whether the rental-only pickup zones are asked for.
            const timeLabels = {
                default: @json(translate('Approximate delivery time')),
                rental: @json(translate('Approximate pickup time')),
                service: @json(translate('Approximate service time')),
            };
            const pickup = document.getElementById('store-pickup-zones');
            const pickupSelect = document.getElementById('pickup_zones');

            function applyType() {
                const type = moduleSelect.selectedOptions[0]?.dataset.type || '';
                document.getElementById('store-time-label').textContent = timeLabels[type] || timeLabels.default;

                const isRental = type === 'rental';
                pickup.hidden = !isRental;
                $(pickupSelect).prop('disabled', !isRental).trigger('change.select2');
            }

            $(moduleSelect).on('change', applyType);

            // Through jQuery: select2 fires its change that way, and the map sets the zone for the
            // admin when they click inside one, which a native listener would not hear.
            $(zoneSelect).on('change', function () {
                // A different zone can invalidate what was chosen under the old one.
                preselect = null;
                load(this.value);
            });

            $(zoneSelect.form).on('reset', function () {
                preselect = null;
                // After the browser has restored the markup's own values, like the reset handler
                // above this one.
                setTimeout(function () {
                    $(pickupSelect).val(null).trigger('change.select2');
                    load(zoneSelect.value);
                });
            });

            // A zone may already be set: an admin limited to one zone, or a refused submit coming
            // back with the choice made.
            load(zoneSelect.value);
        })();
    </script>
    @include('admin-views.vendor.partials._vendor_select_script')
@endpush
