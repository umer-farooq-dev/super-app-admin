@extends('layouts.admin.app')

@section('title',translate('React landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
<div class="content container-fluid tps">
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h1 class="page-header-title">
                <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/outline/landing.svg') }}" alt=""></span>
                <span>{{ translate('React landing page') }}</span>
            </h1>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
        </div>
    </div>
    <div class="mb-3">
        <div class="js-nav-scroller tabs-slide-wrap position-relative hs-nav-scroller-horizontal">
            @include('admin-views.business-settings.landing-page-settings.top-menu-links.react-landing-page-links')
            <div class="arrow-area">
                <div class="button-prev align-items-center">
                    <button type="button"
                        class="btn btn-click-prev mr-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                        <i class="tio-chevron-left fs-24"></i>
                    </button>
                </div>
                <div class="button-next align-items-center">
                    <button type="button"
                        class="btn btn-click-next ml-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                        <i class="tio-chevron-right fs-24"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    @php($available_zone_title=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','react_landing_page')->where('key','available_zone_title')->first())
    @php($available_zone_short_description=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','react_landing_page')->where('key','available_zone_short_description')->first())
    @php($available_zone_status=\App\Models\DataSetting::withoutGlobalScope('translate')->where('type','react_landing_page')->where('key','available_zone_status')->first())
    @php($available_zone_status = $available_zone_status ? $available_zone_status->value : 0)
    @php($zones = \App\CentralLogics\Helpers::zones_dropdown(activeOnly: true))
    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)

    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-map-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Available zone Section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('If you turn off the availability status, this section will not show on the website') }}</p>
            </div>
            <div class="tps-card__aside">
                <button type="button" class="btn btn-outline-primary offcanvas-trigger"
                        data-target="#AvailableZone_section">
                    <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                </button>
                <form
                    action="{{ route('admin.business-settings.statusUpdate', ['type' => 'react_landing_page', 'key' => 'available_zone_status']) }}"
                    method="get" id="CheckboxStatus_form">
                </form>
                <label class="toggle-switch toggle-switch-sm m-0" for="CheckboxStatus">
                    <input type="checkbox" data-id="CheckboxStatus" data-type="status"
                           data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                           data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                           data-title-on="{{ translate('Do you want to turn on this section?') }}"
                           data-title-off="{{ translate('Do you want to turn off this section?') }}"
                           data-text-on="<p>{{ translate('If you turn this on, the section will be shown on the React landing page.') }}"
                           data-text-off="<p>{{ translate('If you turn this off, the section will not be shown on the React landing page.') }}</p>"
                           class="toggle-switch-input  status dynamic-checkbox" id="CheckboxStatus"
                        {{ $available_zone_status ? 'checked' : '' }}>
                    <span class="toggle-switch-label text">
                        <span class="toggle-switch-indicator"></span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    <form id="zone-setup-form"
          action="{{ route('admin.business-settings.react-landing-page-settings-update', 'available-zone-section') }}"
          method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-text"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Available Zone Content') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Manage delivery zones or cities available for your service.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div>
                    @if($language)
                        <ul class="nav nav-tabs mb-3 border-0">
                            <li class="nav-item">
                                <a class="nav-link lang_link active"
                                   href="#"
                                   id="default-link">{{ translate('Default') }}</a>
                            </li>
                            @foreach (json_decode($language) as $lang)
                                <li class="nav-item">
                                    <a class="nav-link lang_link"
                                       href="#"
                                       id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($language)
                        <div class="lang_form"
                             id="default-form">
                            <div class="form-group tps-field mb-3">
                                <label class="tps-field__label"
                                       for="default_title">{{ translate('messages.Title') }}
                                    ({{ translate('Default') }})<span class="form-label-secondary"
                                                                       data-toggle="tooltip"
                                                                       data-placement="right"
                                                                       data-original-title="{{ translate('Character limit') }}: 50">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span>
                                </label>
                                <input type="text" name="available_zone_title[]" maxlength="50"
                                       id="default_title"
                                       class="form-control" placeholder="{{ translate('messages.Title') }}"
                                       value="{{$available_zone_title?->getRawOriginal('value')}}">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                            </div>
                            <input type="hidden" name="lang[]" value="default">
                            <div class="form-group tps-field mb-0">
                                <label class="tps-field__label"
                                       for="default_short_description">{{ translate('messages.Sub Title') }}
                                    ({{ translate('Default') }})<span class="form-label-secondary"
                                                                       data-toggle="tooltip"
                                                                       data-placement="right"
                                                                       data-original-title="{{ translate('Character limit') }}: 1000">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span></label>
                                <textarea name="available_zone_short_description[]"
                                          id="default_short_description"
                                          maxlength="1000"
                                          placeholder="{{translate('Short description')}}"
                                          class="form-control min-h-90px ckeditor">{{$available_zone_short_description?->getRawOriginal('value')}}</textarea>
                            </div>
                        </div>
                        @foreach (json_decode($language) as $lang)
                                <?php
                                if (isset($available_zone_title->translations) && count($available_zone_title->translations)) {
                                    $available_zone_title_translate = [];
                                    foreach ($available_zone_title->translations as $t) {
                                        if ($t->locale == $lang && $t->key == 'available_zone_title') {
                                            $available_zone_title_translate[$lang]['value'] = $t->value;
                                        }
                                    }

                                }
                                if (isset($available_zone_short_description->translations) && count($available_zone_short_description->translations)) {
                                    $available_zone_short_description_translate = [];
                                    foreach ($available_zone_short_description->translations as $t) {
                                        if ($t->locale == $lang && $t->key == 'available_zone_short_description') {
                                            $available_zone_short_description_translate[$lang]['value'] = $t->value;
                                        }
                                    }

                                }
                                ?>
                            <div class="d-none lang_form"
                                 id="{{ $lang }}-form">
                                <div class="form-group tps-field mb-3">
                                    <label class="tps-field__label"
                                           for="{{ $lang }}_title">{{ translate('messages.Title') }}
                                        ({{ strtoupper($lang) }})<span class="form-label-secondary"
                                                                       data-toggle="tooltip"
                                                                       data-placement="right"
                                                                       data-original-title="{{ translate('Character limit') }}: 50">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span>
                                    </label>
                                    <input type="text" name="available_zone_title[]" maxlength="50"
                                           id="{{ $lang }}_title"
                                           class="form-control"
                                           value="{{ $available_zone_title_translate[$lang]['value']??'' }}"
                                           placeholder="{{ translate('messages.Title') }}">
                                    <span
                                        class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                </div>
                                <input type="hidden" name="lang[]" value="{{ $lang }}">
                                <div class="form-group tps-field mb-0">
                                    <label class="tps-field__label"
                                           for="{{ $lang }}_short_description">{{ translate('messages.Sub Title') }}
                                        ({{ strtoupper($lang) }})<span class="form-label-secondary"
                                                                       data-toggle="tooltip"
                                                                       data-placement="right"
                                                                       data-original-title="{{ translate('Character limit') }}: 1000">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span></label>
                                    <textarea name="available_zone_short_description[]"
                                              id="{{ $lang }}_short_description"
                                              maxlength="1000"
                                              placeholder="{{translate('Short description')}}"
                                              class="form-control min-h-90px ckeditor">{{ $available_zone_short_description_translate[$lang]['value']??'' }}</textarea>
                                </div>
                            </div>
                        @endforeach
                    @else
                        <div id="default-form">
                            <div class="form-group tps-field mb-3">
                                <label class="tps-field__label"
                                       for="default_title">{{ translate('messages.Title') }}
                                    ({{ translate('Default') }})</label>
                                <input type="text" name="available_zone_title[]" maxlength="50"
                                       id="default_title"
                                       class="form-control"
                                       value="{{$available_zone_title?->getRawOriginal('value')}}"
                                       placeholder="{{ translate('messages.Title') }}">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                            </div>
                            <input type="hidden" name="lang[]" value="default">
                            <div class="form-group tps-field mb-0">
                                <label class="tps-field__label"
                                       for="default_short_description">{{ translate('Short description') }}
                                </label>
                                <textarea name="available_zone_short_description[]"
                                          id="default_short_description"
                                          maxlength="1000"
                                          placeholder="{{translate('Short description')}}"
                                          class="form-control min-h-90px ckeditor">{{$available_zone_short_description?->getRawOriginal('value')}}</textarea>
                            </div>
                        </div>
                    @endif
                </div>
                <div class="tps-note tps-note--info mt-3">
                    <i class="tio-info-outined"></i>
                    <p>
                        <strong>{{ translate('Note') }}:</strong> {{ translate('Add a title, description and images for each zone') }}: <a href="{{ route('admin.business-settings.zone.home') }}" target="_blank" class="text--underline text-006AE5">{{ translate('Zone setup') }}</a>.
                        {{ translate('Zones you create appear on the landing page') }}: {{ translate('React Landing') }}.
                    </p>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
            </div>
        </div>
    </form>
</div>

    <div id="AvailableZone_section"
         class="custom-offcanvas offcanvas-750 offcanvas-xxl-950 d-flex flex-column justify-content-between">
        <form action="{{ route('taxvat.store') }}" method="post">
            <div>
                <div
                    class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                    <div class="py-1">
                        <h3 class="mb-0 line--limit-1">{{ translate('messages.Available zone section Preview') }}</h3>
                    </div>
                    <button type="button"
                            class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                            aria-label="Close">
                        &times;
                    </button>
                </div>
                <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                    <section class="common-section-view bg-white border rounded-10 my-xl-0 mx-xl-0">
                        <div
                            class="common-section-inner d-flex flex-xl-nowrap justify-content-xl-between justify-content-center flex-wrap align-items-center gap-xxl-20 bg-fafafa rounded-10 p-3">
                            <div class="max-w-400px">
                                <h2 class="mb-xl-2 mb-1 fs-24">
                                    {!! \App\CentralLogics\Helpers::highlightWords(text:$available_zone_title?->value ?? 'Available Delivery $Areas / Zone$') !!}
                                </h2>
                                @if($available_zone_short_description?->value)
                                    <p class="text-title fs-12 mb-20">
                                        {!! nl2br($available_zone_short_description?->value) !!}
                                    </p>
                                @else
                                    <p class="text-title fs-12 mb-20">
                                        We offer delivery services across a wide range of regions. To see if we deliver
                                        to your area, check our list of available delivery zones or use our delivery
                                    </p>
                                    <ul class="zone-all-area d-flex flex-wrap gap-2 list-checked">
                                        <li class="text-title py-1 pr-xxl-2">✅ 25+ Active Zones</li>
                                        <li class="text-title py-1 pr-xxl-2">🚚 Fast Coverage Expanding</li>
                                        <li class="text-title py-1 pr-xxl-2">⏱ Avg Delivery 30 Min</li>
                                        <li class="text-title py-1 pr-xxl-2">📦 Parcel, Grocery, Food & More</li>
                                    </ul>
                                @endif

                            </div>
                            <div class="max-w-390">
                                <div
                                    class="border-0 bg-white shadow-sm rounded p-xl-3 p-2 d-flex flex-wrap gap-3 available-zone-tag">
                                    @foreach($zones as $zone)
                                        <a href="javascript:void(0)"
                                           class="text-title d-inline-block fs-14 border rounded-10 py-2 px-xl-4 px-3 text-center"
                                           data-toggle="tooltip"
                                           data-placement="top" data-html="true" data-title="
                                    <div class='text-left'>
                                        <span class='fs-16 d-block font-semibold text-white'>Barisal City</span>
                                        <span class='fs-12 text-white-80'>Modules are Grocery, Pharmacy, Food, Shop.</span>
                                    </div>">
                                            {{$zone->name}}
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </form>
    </div>
    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

    @include('admin-views.business-settings.landing-page-settings.partial.how-it-work-react')
@endsection
@push('script_2')
    <script src="{{asset('public/assets/admin/ckeditor/ckeditor.js')}}"></script>
    <script>
        "use strict";
        $(document).ready(function () {
            $('.ckeditor').ckeditor();
        });
    </script>
@endpush
