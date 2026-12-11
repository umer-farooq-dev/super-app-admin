@extends('layouts.admin.app')

@section('title', translate('Create new provider'))

@push('css_or_js')
    {{-- The same design as the service module's Add provider page. --}}
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/store-form.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/store-form.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/subscriber-detail.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/subscriber-detail.css')) }}">
    <link rel="stylesheet" href="{{ asset('Modules/Rental/public/assets/css/admin/provider-create.css') }}">
@endpush

@section('content')
    <div class="content container-fluid tps stf pcf">
        <div class="page-header">
            <h1 class="page-header-title text-break">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/provider-add.svg') }}" alt="">
                </span>
                <span>{{ translate('Create new provider') }}</span>
            </h1>
        </div>

        <form action="#" method="post" enctype="multipart/form-data" id="providerFormSubmit" class="row g-3">
            @csrf
            <input type="hidden" name="business_plan" id="business_plan" value="{{ $defaultPlan === 'commission' ? 'commission-base' : 'subscription-base' }}">
            <input type="hidden" name="package_id" id="package_id" value="{{ $defaultPlan === 'commission' ? '' : $defaultPlan }}">

            <div class="col-12">
                <div class="tps-card">
                    <ol class="pcf-steps">
                        <li class="pcf-step is-active" data-step="1">
                            <span class="pcf-step__num">1</span>
                            <span>{{ translate('Business basic setup') }}</span>
                        </li>
                        <li class="pcf-step" data-step="2">
                            <span class="pcf-step__num">2</span>
                            <span>{{ translate('Business plan setup') }}</span>
                        </li>
                    </ol>
                </div>
            </div>

            <div class="col-12" id="businessSetup">
                <div class="row g-3">
                    <div class="col-lg-7">
                        <div class="tps-card stf-fill">
                            <div class="tps-card__head">
                                <span class="tps-card__brand"><i class="tio-shop-outlined"></i></span>
                                <div class="tps-card__titles">
                                    <h2 class="tps-card__title">{{ translate('Basic information') }}</h2>
                                    <p class="tps-card__subtitle">{{ translate('The name and address customers see, in every language you offer.') }}</p>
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
                                                @foreach ($languages as $lang => $langLabel)
                                                    <li class="nav-item">
                                                        <a class="nav-link lang_link" href="#"
                                                           id="{{ $lang }}-link">{{ $langLabel }}</a>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif

                                    <div class="lang_form" id="default-form">
                                        <input type="hidden" name="lang[]" value="default">
                                        <div class="tps-field mb-3">
                                            <label class="tps-field__label" for="default_name">
                                                {{ translate('Name') }} ({{ translate('Default') }})
                                                <span class="tps-req">*</span>
                                            </label>
                                            <input type="text" name="name[]" id="default_name" class="form-control"
                                                   placeholder="{{ translate('messages.Provider name') }}" value="{{ old('default_name') }}" required>
                                        </div>
                                        <div class="tps-field">
                                            <label class="tps-field__label" for="default_address">
                                                {{ translate('messages.Address') }} ({{ translate('Default') }})
                                                <span class="tps-req">*</span>
                                            </label>
                                            <textarea name="address[]" id="default_address" rows="3"
                                                      placeholder="{{ translate('messages.Address') }}" class="form-control min-h-90px"></textarea>
                                        </div>
                                    </div>
                                    @foreach (array_keys($languages) as $lang)
                                        <div class="d-none lang_form" id="{{ $lang }}-form">
                                            <input type="hidden" name="lang[]" value="{{ $lang }}">
                                            <div class="tps-field mb-3">
                                                <label class="tps-field__label" for="{{ $lang }}_name">
                                                    {{ translate('Name') }} ({{ strtoupper($lang) }})
                                                    <span class="tps-opt">({{ translate('Optional') }})</span>
                                                </label>
                                                <input type="text" name="name[]" id="{{ $lang }}_name" class="form-control"
                                                       placeholder="{{ translate('messages.Provider name') }}">
                                            </div>
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="{{ $lang }}_address">
                                                    {{ translate('messages.Address') }} ({{ strtoupper($lang) }})
                                                    <span class="tps-opt">({{ translate('Optional') }})</span>
                                                </label>
                                                <textarea name="address[]" id="{{ $lang }}_address" rows="3"
                                                          placeholder="{{ translate('messages.Address') }}" class="form-control min-h-90px"></textarea>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                <div class="tps-group">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="choice_zones">
                                                    {{ translate('messages.Business zone') }}
                                                    <span class="tps-req">*</span>
                                                    <span data-toggle="tooltip" data-placement="right"
                                                          data-original-title="{{ translate('messages.Select the zone from where the business will be operated') }}"><i class="tio-info text-muted"></i></span>
                                                </label>
                                                <select name="zone_id" id="choice_zones" required class="form-control js-select2-custom"
                                                        data-zone-coordinates-url="{{ route('admin.zone.get-coordinates', ['id' => 'PLACEHOLDER_ID']) }}"
                                                        data-placeholder="{{ translate('Select zone') }}">
                                                    <option value="" selected disabled>{{ translate('Select zone') }}</option>
                                                    @foreach ($zones as $zone)
                                                        @if (! $adminZoneId || $adminZoneId == $zone->id)
                                                            <option value="{{ $zone->id }}">{{ $zone->name }}</option>
                                                        @endif
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <div class="tps-field pickup-zone-tag">
                                                <label class="tps-field__label" for="pickup_zones">
                                                    {{ translate('Pickup zone') }}
                                                    <span class="tps-req">*</span>
                                                    <span data-toggle="tooltip" data-placement="right"
                                                          data-original-title="{{ translate('messages.Select zones from where customer can choose their pickup locations for trip booking') }}"><i class="tio-info text-muted"></i></span>
                                                </label>
                                                <select name="pickup_zones[]" id="pickup_zones" class="form-control multiple-select2" multiple="multiple">
                                                    @foreach ($zones as $zone)
                                                        @if (! $adminZoneId)
                                                            <option value="{{ $zone->id }}">{{ $zone->name }}</option>
                                                        @elseif ($adminZoneId == $zone->id)
                                                            <option value="{{ $zone->id }}" selected>{{ $zone->name }}</option>
                                                        @endif
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <div class="tps-field">
                                                <label class="tps-field__label" for="min">
                                                    {{ translate('Approximate pickup time') }}
                                                    <span class="tps-req">*</span>
                                                </label>
                                                <div class="stf-duration floating--date-inner">
                                                    <div class="stf-duration__item">
                                                        <span class="stf-duration__tag">{{ translate('Min') }}</span>
                                                        <input id="min" type="number" name="minimum_delivery_time"
                                                               class="form-control" min="0" placeholder="20" required>
                                                    </div>
                                                    <div class="stf-duration__item">
                                                        <span class="stf-duration__tag">{{ translate('Max') }}</span>
                                                        <input id="max" type="number" name="maximum_delivery_time"
                                                               class="form-control" min="0" placeholder="30" required>
                                                    </div>
                                                    <div class="stf-duration__item stf-duration__unit">
                                                        <select name="delivery_time_type" id="delivery_time_type" class="custom-select"
                                                                aria-label="{{ translate('Approximate pickup time') }}">
                                                            <option value="min">{{ translate('messages.minutes') }}</option>
                                                            <option value="hours">{{ translate('messages.hours') }}</option>
                                                            <option value="days">{{ translate('messages.days') }}</option>
                                                        </select>
                                                    </div>
                                                </div>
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
                                    <p class="tps-card__subtitle">{{ translate('Please mark the exact business location to help customers find it easily.') }}</p>
                                </div>
                            </div>
                            <div class="tps-card__body">
                                <div class="stf-map map-for-vndor map_custom-controls position-relative">
                                    <input id="pac-input" class="controls rounded initial-8"
                                           title="{{ translate('Search your location') }}" type="text"
                                           placeholder="{{ translate('Search') }}" />
                                    <div id="map"></div>
                                    <div class="d-flex bg-white align-items-center gap-1 laglng-controller"
                                         title="{{ translate('messages.Click the map to set the provider latitude and longitude') }}">
                                        <div id="latlng" class="d-flex">
                                            <input type="text" id="latitude" name="latitude"
                                                   class="border-0 p-0 m-0 text-center outline-0"
                                                   placeholder="{{ translate('messages.Ex') }}: -94.22213"
                                                   value="{{ old('latitude') }}" required readonly>
                                            <span class="text-gray1">|</span>
                                            <input type="text" id="longitude" name="longitude"
                                                   class="border-0 p-0 m-0 text-center outline-0"
                                                   placeholder="{{ translate('messages.Ex') }}: 103.344322"
                                                   value="{{ old('longitude') }}" required readonly>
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
                                    <p class="tps-card__subtitle">{{ translate('Shown on the provider page, in search results and in the customer app.') }}</p>
                                </div>
                            </div>
                            <div class="tps-card__body">
                                <div class="stf-media">
                                    @foreach ([
                                        ['name' => 'logo', 'id' => 'customFileEg1', 'ratio' => 'ratio-1', 'ratio_label' => '1:1', 'label' => translate('Logo'), 'required' => true],
                                        ['name' => 'cover_photo', 'id' => 'coverImageUpload', 'ratio' => 'ratio-2-1', 'ratio_label' => '2:1', 'label' => translate('Cover'), 'required' => false],
                                    ] as $upload)
                                        <div class="stf-media__item">
                                            <div class="upload-file_custom {{ $upload['ratio'] }} h-100px">
                                                <input type="file" name="{{ $upload['name'] }}" id="{{ $upload['id'] }}"
                                                       class="upload-file__input single_file_input"
                                                       accept=".webp, .jpg, .jpeg, .png">
                                                <label class="upload-file__wrapper w-100 h-100 m-0">
                                                    <div class="upload-file-textbox text-center">
                                                        <img width="22" class="svg" src="{{ asset('public/assets/admin/img/document-upload.svg') }}" alt="">
                                                        <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                                            <span class="theme-clr">{{ translate('Add image') }}</span>
                                                        </h6>
                                                    </div>
                                                    <img class="upload-file-img" loading="lazy" src="" data-default-src="" alt="" style="display: none;">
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
                                                <p class="stf-media__label">{{ $upload['label'] }} @if ($upload['required'])<span class="tps-req">*</span>@endif</p>
                                                <p class="stf-media__hint">{{ translate('Ratio') }} ({{ $upload['ratio_label'] }})</p>
                                                <p class="stf-media__hint">JPG, JPEG, PNG, WEBP · {{ translate('Maximum size') }}: 2 MB</p>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        {{-- A provider belongs to an existing vendor (multi-store plan, decision #9); the
                             owner's sign-in lives on the vendor's page. Email and phone here are the
                             provider's own business contact. --}}
                        <div class="tps-card">
                            <div class="tps-card__head">
                                <span class="tps-card__brand"><i class="tio-user-outlined"></i></span>
                                <div class="tps-card__titles">
                                    <h2 class="tps-card__title">{{ translate('Vendor & business contact') }}</h2>
                                    <p class="tps-card__subtitle">{{ translate('Who owns this provider, and the email and phone customers reach it on.') }}</p>
                                </div>
                            </div>
                            <div class="tps-card__body">
                                <div class="row g-3">
                                    <div class="col-md-4 col-sm-6">
                                        <div class="tps-field">
                                            <label class="tps-field__label" for="vendor_id">
                                                {{ translate('Vendor') }} <span class="tps-req">*</span>
                                            </label>
                                            <select name="vendor_id" id="vendor_id" class="form-control js-vendor-select" required
                                                    data-placeholder="{{ translate('Select vendor') }}"
                                                    data-url="{{ route('admin.users.vendor.dropdown') }}"></select>
                                            <p class="stf-media__hint mt-1 mb-0">
                                                {{ translate('Not listed?') }}
                                                <a href="{{ route('admin.users.vendor.add-new') }}" target="_blank">{{ translate('Add a new vendor') }}</a>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="col-md-4 col-sm-6">
                                        <div class="tps-field">
                                            <label class="tps-field__label" for="email">
                                                {{ translate('Business email') }} <span class="tps-req">*</span>
                                            </label>
                                            <input type="email" id="email" name="email" class="form-control"
                                                   placeholder="{{ translate('messages.Ex') }}: ex@example.com" value="{{ old('email') }}" required>
                                        </div>
                                    </div>
                                    <div class="col-md-4 col-sm-6">
                                        <div class="tps-field">
                                            <label class="tps-field__label" for="phone">
                                                {{ translate('Business phone') }} <span class="tps-req">*</span>
                                            </label>
                                            <input type="tel" id="phone" name="phone" class="form-control"
                                                   placeholder="{{ translate('messages.Ex') }}: 017********" value="{{ old('phone') }}" required>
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
                                    <p class="tps-card__subtitle">{{ translate('Tax registration details for this business.') }}</p>
                                </div>
                            </div>
                            <div class="tps-card__body">
                                <div class="row g-3">
                                    <div class="col-md-8 col-xxl-9">
                                        <div class="row g-3">
                                            <div class="col-sm-6">
                                                <div class="tps-field">
                                                    <label class="tps-field__label" for="tin">
                                                        {{ translate('Taxpayer identification Number(TIN)') }}
                                                        <span class="tps-opt">({{ translate('Optional') }})</span>
                                                    </label>
                                                    <input type="text" id="tin" name="tin" class="form-control"
                                                           placeholder="{{ translate('Type your taxpayer identification Number(TIN)') }}">
                                                </div>
                                            </div>
                                            <div class="col-sm-6">
                                                <div class="tps-field">
                                                    <label class="tps-field__label" for="tin_expire_date">
                                                        {{ translate('Expire date') }}
                                                        <span class="tps-opt">({{ translate('Optional') }})</span>
                                                    </label>
                                                    <input type="date" id="tin_expire_date" name="tin_expire_date" class="form-control">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4 col-xxl-3">
                                        <div class="stf-doc single-document-uploaderwrap">
                                            <p class="stf-media__label">{{ translate('TIN certificate') }}</p>
                                            <p class="stf-media__hint mb-3">PDF, DOC, JPG, PNG · {{ translate('Maximum size') }}: 2 MB</p>
                                            <div class="form-group max-w-280 mx-auto mb-0 position-relative">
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
                                                               accept=".doc, .pdf, .jpg, .png, .jpeg">
                                                        <div class="textbox">
                                                            <img width="40" height="40" class="svg" src="{{ asset('public/assets/admin/img/doc-uploaded.png') }}" alt="">
                                                            <p class="fs-12 mb-0 px-1 text-center">
                                                                {{ translate('messages.Select a file or') }}
                                                                <span class="font-semibold">{{ translate('Drag & drop') }}</span>
                                                                {{ translate('messages.Here.') }}
                                                            </p>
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
                                <button type="button" id="nextStep" class="btn btn--primary min-w-120px">{{ translate('messages.Next') }} <i class="tio-arrow-forward"></i></button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 d-none" id="businessPlan">
                <div class="row g-3">
                    <div class="col-12">
                        <div class="tps-card">
                            <div class="tps-card__head">
                                <span class="tps-card__brand"><i class="tio-crown"></i></span>
                                <div class="tps-card__titles">
                                    <h2 class="tps-card__title">{{ translate('Choose business plan') }}</h2>
                                    <p class="tps-card__subtitle">{{ translate('messages.Pay per transaction or enjoy unlimited access with a subscription.') }}</p>
                                </div>
                            </div>
                            <div class="tps-card__body">
                                <div class="spm pcf-plans">
                                    <div class="spm-plans" role="radiogroup" aria-label="{{ translate('Choose business plan') }}">
                                        @if ($showCommission)
                                            <label class="spm-plan">
                                                <input type="radio" class="sr-only" name="plan_choice" value="commission" @checked($defaultPlan === 'commission')>
                                                <span class="pcf-plan__check" aria-hidden="true"></span>
                                                <span class="spm-plan__name">{{ translate('Commission base') }}</span>
                                                <span class="spm-plan__price">
                                                    <span class="spm-plan__amount">{{ $admin_commission ?? 0 }}%</span>
                                                    <span class="spm-plan__period">{{ translate('Commission per trip') }}</span>
                                                </span>
                                                <span class="spm-plan__desc">{{ translate('Pay a commission on each trip instead of a fixed fee, with every feature included.') }}</span>
                                                <span class="spm-plan__features">
                                                    <span class="spm-feat"><i class="tio-checkmark-circle" aria-hidden="true"></i> <span>{{ translate('All features included') }}</span></span>
                                                </span>
                                            </label>
                                        @endif
                                        @if ($showPackages)
                                            @foreach ($packages as $package)
                                                <label class="spm-plan">
                                                    <input type="radio" class="sr-only" name="plan_choice" value="{{ $package->id }}" @checked($defaultPlan === (string) $package->id)>
                                                    <span class="pcf-plan__check" aria-hidden="true"></span>
                                                    <span class="spm-plan__name">{{ $package->package_name }}</span>
                                                    <span class="spm-plan__price">
                                                        <span class="spm-plan__amount">{{ $packagePrices[$package->id] }}</span>
                                                        <span class="spm-plan__period">/ {{ $package->validity }} {{ translate('messages.days') }}</span>
                                                    </span>
                                                    <span class="spm-plan__features">
                                                        <span class="spm-feat">
                                                            <i class="tio-checkmark-circle" aria-hidden="true"></i>
                                                            @if ($package->max_order == 'unlimited')
                                                                <span>{{ translate('Unlimited trips') }}</span>
                                                            @else
                                                                <span>{{ translate('messages.Trips') }}: {{ $package->max_order }}</span>
                                                            @endif
                                                        </span>
                                                        <span class="spm-feat">
                                                            <i class="tio-checkmark-circle" aria-hidden="true"></i>
                                                            @if ($package->max_product == 'unlimited')
                                                                <span>{{ translate('messages.Unlimited uploads') }}</span>
                                                            @else
                                                                <span>{{ translate('messages.uploads') }}: {{ $package->max_product }}</span>
                                                            @endif
                                                        </span>
                                                        <span class="spm-feat {{ $package->mobile_app ? '' : 'is-off' }}">
                                                            <i class="{{ $package->mobile_app ? 'tio-checkmark-circle' : 'tio-clear-circle' }}" aria-hidden="true"></i>
                                                            <span>{{ translate('Mobile app') }}</span>
                                                        </span>
                                                        <span class="spm-feat {{ $package->chat ? '' : 'is-off' }}">
                                                            <i class="{{ $package->chat ? 'tio-checkmark-circle' : 'tio-clear-circle' }}" aria-hidden="true"></i>
                                                            <span>{{ translate('messages.Chatting options') }}</span>
                                                        </span>
                                                        <span class="spm-feat {{ $package->review ? '' : 'is-off' }}">
                                                            <i class="{{ $package->review ? 'tio-checkmark-circle' : 'tio-clear-circle' }}" aria-hidden="true"></i>
                                                            <span>{{ translate('Review section') }}</span>
                                                        </span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        @endif
                                    </div>
                                    @if (! $showCommission && $packages->isEmpty())
                                        <p class="text-center text-muted mb-0">{{ translate('No package found') }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 tps-actions--sticky">
                        <div class="tps-card">
                            <div class="tps-card__foot">
                                <button type="button" id="backBusinessSetup" class="btn btn--reset min-w-120px"><i class="tio-arrow-backward"></i> {{ translate('Back') }}</button>
                                <button type="submit" id="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

<div class="d-none" id="data-set"
    data-admin-zone-id="{{ $adminZoneId }}"
    data-lat="{{ $defaultLocation['lat'] ?? '23.757989' }}"
    data-lng="{{ $defaultLocation['lng'] ?? '90.360587' }}"
    data-get-all-modules-url="{{ route('restaurant.get-all-modules') }}"
    data-store-name-required="{{ translate('Provider name is required') }}"
    data-store-address-required="{{ translate('Provider address is required') }}"
    data-select-zone="{{ translate('You must select a zone') }}"
    data-map-latlong-required="{{ translate('Click the map to set the latitude and longitude') }}"
    data-pickup-zone-required="{{ translate('You must select a pickup zone') }}"
    data-min-delivery-time-required="{{ translate('Minimum delivery time is required') }}"
    data-max-delivery-time-required="{{ translate('Max delivery time is required') }}"
    data-vendor-required="{{ translate('messages.Select a vendor') }}"
    data-phone-required="{{ translate('Valid phone number is required') }}"
    data-email-required="{{ translate('Email is required') }}"
    data-select_pickup_zone="{{ translate('Select pickup zone') }}"
></div>

@endsection

@push('script_2')

    <script src="{{ asset('public/assets/admin/js/file-preview/pdf.min.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/file-preview/pdf-worker.min.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/file-preview/add-multiple-document-upload.js') }}"></script>
    <script>
        window.mapConfig = {
            defaultLocation: {!! json_encode($defaultLocation ?: 0) !!},
            oldLat: parseFloat("{{ old('latitude') }}"),
            oldLng: parseFloat("{{ old('longitude') }}"),
            oldZoneId: "{{ old('zone_id') }}",
            oldAddress: @json(old('address.0')),
            translations: {
                selectedLocation: "{{ translate('Selected location') }}",
                clickMap: "{{ translate('messages.Click the map to set the provider latitude and longitude') }}",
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
    <script src="{{ asset('public/assets/admin/js/view-pages/map-functionality.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/map-functionality.js')) }}"></script>
    @include('partials._google-maps', ['callback' => 'initMap'])
    <script src="{{ asset('Modules/Rental/public/assets/js/admin/view-pages/provider-create.js') }}?v={{ @filemtime(base_path('Modules/Rental/public/assets/js/admin/view-pages/provider-create.js')) }}"></script>
    @include('admin-views.vendor.partials._vendor_select_script')

@endpush
