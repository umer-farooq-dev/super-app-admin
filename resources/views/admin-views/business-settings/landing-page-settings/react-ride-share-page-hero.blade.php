@extends('layouts.admin.app')

@section('title', translate('React ride share page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
@php($role = request('role') === 'rider' ? 'rider' : 'customer')
@php($keyPrefix = $role === 'rider' ? 'rider_' : '')
@php($tabPrefix = $role === 'rider' ? 'rider-' : '')
@php($language = \App\CentralLogics\Helpers::get_business_settings('language'))
<div class="content container-fluid tps">
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h1 class="page-header-title">
                <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/outline/landing.svg') }}" alt=""></span>
                <span>{{ translate('React ride share page') }}</span>
            </h1>
        </div>
    </div>

    <div class="mb-3">
        <div class="tabs-slide-wrap">
            <div class="js-nav-scroller hs-nav-scroller-horizontal">
                <ul class="nav nav-tabs tabs-inner border-0 nav--tabs nav--pills">
                    <li class="nav-item tabs-slide_items">
                        <a class="nav-link {{ $role === 'customer' ? 'active' : '' }}" @if ($role === 'customer') aria-current="page" @endif
                           href="{{ url()->current() }}?role=customer">{{ translate('Customer') }}</a>
                    </li>
                    <li class="nav-item tabs-slide_items">
                        <a class="nav-link {{ $role === 'rider' ? 'active' : '' }}" @if ($role === 'rider') aria-current="page" @endif
                           href="{{ url()->current() }}?role=rider">{{ translate('Rider') }}</a>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    @php($hero_section_status = \App\Models\DataSetting::where('type', 'react_ride_share_page')->where('key', $keyPrefix.'hero_section_status')->first())
    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-star-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Hero Section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('If you turn off the availability status, this section will not show on the website') }}</p>
            </div>
            <div class="tps-card__aside">
                <button type="button" class="btn btn-outline-primary offcanvas-trigger" data-target="#ride_share_hero_section">
                    <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                </button>
                <form action="{{ route('admin.business-settings.statusUpdate', ['type' => 'react_ride_share_page', 'key' => $keyPrefix.'hero_section_status']) }}"
                      method="get" id="CheckboxStatus_form">
                </form>
                <label class="toggle-switch toggle-switch-sm m-0" for="CheckboxStatus">
                    <input type="checkbox" data-id="CheckboxStatus" data-type="status"
                           data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                           data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                           data-title-on="{{ translate('Do you want to turn on this section?') }}"
                           data-title-off="{{ translate('Do you want to turn off this section?') }}"
                           data-text-on="<p>{{ translate('If you turn this on, the section will be shown on the ride-share landing page.') }}</p>"
                           data-text-off="<p>{{ translate('If you turn this off, the section will not be shown on the ride-share landing page.') }}</p>"
                           class="toggle-switch-input status dynamic-checkbox" id="CheckboxStatus"
                        {{ $hero_section_status?->value ? 'checked' : '' }}>
                    <span class="toggle-switch-label text">
                        <span class="toggle-switch-indicator"></span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    @php($hero_intro_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_ride_share_page')->where('key', $keyPrefix.'hero_intro_title')->first())
    @php($hero_intro_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_ride_share_page')->where('key', $keyPrefix.'hero_intro_sub_title')->first())
    @php($hero_intro_image = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_ride_share_page')->where('key', $keyPrefix.'hero_intro_image')->first())
    @php($hero_intro_image_url = $hero_intro_image?->value ? \App\CentralLogics\Helpers::get_full_url('ride_share_hero_section', $hero_intro_image->value, $hero_intro_image->storage[0]?->value ?? 'public', 'aspect_1') : '')
    <form class="custom-validation"
          action="{{ route('admin.business-settings.react-ride-share-page-settings-update', $tabPrefix.'hero-intro') }}"
          method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-text"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Intro Section') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('This is the main website headline, keep it short and impactful.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="row g-4">
                    <div class="col-lg-8">
                        @if ($language)
                            <ul class="nav nav-tabs mb-3 border-0">
                                <li class="nav-item">
                                    <a class="nav-link lang_link active" href="#"
                                       id="default-link">{{ translate('Default') }}</a>
                                </li>
                                @foreach ($language as $lang)
                                    <li class="nav-item">
                                        <a class="nav-link lang_link" href="#"
                                           id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <div class="row g-3">
                            @if ($language)
                                <div class="col-md-12 lang_form default-form">
                                    <div class="row g-3">
                                        <div class="col-12 tps-field">
                                            <label for="hero_intro_title" class="tps-field__label">{{ translate('Title') }}
                                                ({{ translate('Default') }})
                                                <span class="form-label-secondary" data-toggle="tooltip"
                                                      data-placement="right"
                                                      data-original-title="{{ translate('Character limit') }}: 50">
                                                    <i class="tio-info color-A7A7A7"></i>
                                                </span><span class="tps-req">*</span>
                                            </label>
                                            <input id="hero_intro_title" type="text" maxlength="50"
                                                   name="{{ $keyPrefix }}hero_intro_title[]"
                                                   value="{{ $hero_intro_title?->getRawOriginal('value') ?? '' }}"
                                                   class="form-control"
                                                   placeholder="{{ translate('Enter title') }}" required>
                                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                        </div>
                                        <div class="col-12 tps-field">
                                            <label for="hero_intro_sub_title" class="tps-field__label">{{ translate('Sub Title') }}
                                                ({{ translate('Default') }})
                                                <span class="form-label-secondary" data-toggle="tooltip"
                                                      data-placement="right"
                                                      data-original-title="{{ translate('Character limit') }}: 150">
                                                    <i class="tio-info color-A7A7A7"></i>
                                                </span><span class="tps-req">*</span>
                                            </label>
                                            <textarea id="hero_intro_sub_title" rows="3" maxlength="150"
                                                      name="{{ $keyPrefix }}hero_intro_sub_title[]" class="form-control"
                                                      placeholder="{{ translate('Enter subtitle') }}" required>{{ $hero_intro_sub_title?->getRawOriginal('value') ?? '' }}</textarea>
                                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/150</span>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" name="lang[]" value="default">
                                @foreach ($language as $lang)
                                    @php($hero_intro_title_translate = $hero_intro_title?->translations?->first(fn ($t) => $t->locale == $lang && $t->key == $keyPrefix.'hero_intro_title')?->value ?? '')
                                    @php($hero_intro_sub_title_translate = $hero_intro_sub_title?->translations?->first(fn ($t) => $t->locale == $lang && $t->key == $keyPrefix.'hero_intro_sub_title')?->value ?? '')
                                    <div class="col-md-12 d-none lang_form" id="{{ $lang }}-form">
                                        <div class="row g-3">
                                            <div class="col-12 tps-field">
                                                <label for="hero_intro_title{{ $lang }}" class="tps-field__label">{{ translate('Title') }}
                                                    ({{ strtoupper($lang) }})
                                                    <span class="form-label-secondary" data-toggle="tooltip"
                                                          data-placement="right"
                                                          data-original-title="{{ translate('Character limit') }}: 50">
                                                        <i class="tio-info color-A7A7A7"></i>
                                                    </span>
                                                </label>
                                                <input id="hero_intro_title{{ $lang }}" type="text" maxlength="50"
                                                       name="{{ $keyPrefix }}hero_intro_title[]"
                                                       value="{{ $hero_intro_title_translate }}"
                                                       class="form-control"
                                                       placeholder="{{ translate('Enter title') }}">
                                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                            </div>
                                            <div class="col-12 tps-field">
                                                <label for="hero_intro_sub_title{{ $lang }}" class="tps-field__label">{{ translate('Sub Title') }}
                                                    ({{ strtoupper($lang) }})
                                                    <span class="form-label-secondary" data-toggle="tooltip"
                                                          data-placement="right"
                                                          data-original-title="{{ translate('Character limit') }}: 150">
                                                        <i class="tio-info color-A7A7A7"></i>
                                                    </span>
                                                </label>
                                                <textarea id="hero_intro_sub_title{{ $lang }}" rows="3"
                                                          maxlength="150" name="{{ $keyPrefix }}hero_intro_sub_title[]"
                                                          class="form-control"
                                                          placeholder="{{ translate('Enter subtitle') }}">{{ $hero_intro_sub_title_translate }}</textarea>
                                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/150</span>
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                                @endforeach
                            @else
                                <div class="col-12 tps-field">
                                    <label for="hero_intro_title" class="tps-field__label">{{ translate('Title') }}<span class="tps-req">*</span></label>
                                    <input id="hero_intro_title" maxlength="50" type="text"
                                           name="{{ $keyPrefix }}hero_intro_title[]"
                                           value="{{ $hero_intro_title?->getRawOriginal('value') ?? '' }}"
                                           class="form-control"
                                           placeholder="{{ translate('Enter title') }}" required>
                                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                </div>
                                <div class="col-12 tps-field">
                                    <label for="hero_intro_sub_title" class="tps-field__label">{{ translate('Sub Title') }}<span class="tps-req">*</span></label>
                                    <textarea id="hero_intro_sub_title" rows="3" maxlength="150"
                                              name="{{ $keyPrefix }}hero_intro_sub_title[]" class="form-control"
                                              placeholder="{{ translate('Enter subtitle') }}" required>{{ $hero_intro_sub_title?->getRawOriginal('value') ?? '' }}</textarea>
                                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/150</span>
                                </div>
                                <input type="hidden" name="lang[]" value="default">
                            @endif
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="text-center">
                            <div class="mb-3">
                                <span class="tps-field__label justify-content-center">{{ translate('Upload image') }}<span class="tps-req">*</span></span>
                            </div>
                            @include('admin-views.partials._image-uploader', [
                                'name' => $keyPrefix.'hero_intro_image',
                                'id' => $keyPrefix.'hero_intro_image',
                                'ratio' => '1:1',
                                'imageExtension' => IMAGE_EXTENSION,
                                'imageFormat' => IMAGE_FORMAT,
                                'maxSize' => MAX_FILE_SIZE,
                                'isRequired' => !$hero_intro_image?->value,
                                'existingImage' => $hero_intro_image_url,
                                'textPosition' => 'bottom',
                            ])
                        </div>
                    </div>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
            </div>
        </div>
    </form>

    @php($pointLabels = [1 => translate('First card'), 2 => translate('Second card'), 3 => translate('Third card')])
    <div class="row g-3">
        @foreach ($pointLabels as $i => $pointLabel)
            @php($point_status = \App\Models\DataSetting::where('type', 'react_ride_share_page')->where('key', $keyPrefix."hero_point_status_card_$i")->first())
            @php($point_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_ride_share_page')->where('key', $keyPrefix."hero_point_title_card_$i")->first())
            @php($point_image = \App\Models\DataSetting::where('type', 'react_ride_share_page')->where('key', $keyPrefix."hero_point_image_card_$i")->first())
            @php($point_image_url = $point_image?->value ? \App\CentralLogics\Helpers::get_full_url('ride_share_hero_section', $point_image->value, $point_image->storage[0]?->value ?? 'public', 'aspect_1') : '')
            <div class="col-md-6 col-xl-4">
                <form class="custom-validation"
                      action="{{ route('admin.business-settings.react-ride-share-page-settings-update', $tabPrefix.'hero-point-card-' . $i) }}"
                      method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="tps-card">
                        <div class="tps-card__head align-items-center">
                            <span class="tps-card__brand"><i class="tio-checkmark-circle-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ $pointLabel }}</h2>
                            </div>
                            <div class="tps-card__aside">
                                <label class="toggle-switch toggle-switch-sm d-flex align-items-center gap-2 m-0">
                                    <span class="text-nowrap fs-12 text-title">{{ translate('Status') }}</span>
                                    <input type="checkbox" class="status toggle-switch-input"
                                           name="{{ $keyPrefix }}hero_point_status_card_{{ $i }}"
                                           value="1" {{ $point_status?->value ? 'checked' : '' }}>
                                    <span class="toggle-switch-label text">
                                        <span class="toggle-switch-indicator"></span>
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="text-center mb-4">
                                <span class="tps-field__label justify-content-center">{{ translate('Card Image') }}<span class="tps-req">*</span></span>
                                @include('admin-views.partials._image-uploader', [
                                    'name' => $keyPrefix.'hero_point_image_card_' . $i,
                                    'id' => $keyPrefix.'hero_point_image_card_' . $i,
                                    'ratio' => '1:1',
                                    'imageExtension' => IMAGE_EXTENSION,
                                    'imageFormat' => IMAGE_FORMAT,
                                    'maxSize' => MAX_FILE_SIZE,
                                    'isRequired' => !$point_image?->value,
                                    'existingImage' => $point_image_url,
                                    'pixel' => '80 × 80',
                                    'textPosition' => 'bottom',
                                ])
                            </div>
                            <div>
                                @if ($language)
                                    <ul class="nav nav-tabs mb-3 border-0">
                                        <li class="nav-item">
                                            <a class="nav-link lang_link active" href="#"
                                               id="default-link-card{{ $i }}">{{ translate('Default') }}</a>
                                        </li>
                                        @foreach ($language as $lang)
                                            <li class="nav-item">
                                                <a class="nav-link lang_link" href="#"
                                                   id="{{ $lang }}-link-card{{ $i }}">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                            </li>
                                        @endforeach
                                    </ul>

                                    <div class="lang_form default-form tps-field">
                                        <label for="hero_point_title_card_{{ $i }}" class="tps-field__label">{{ translate('Title') }}
                                            ({{ translate('Default') }})
                                            <span class="form-label-secondary" data-toggle="tooltip"
                                                  data-placement="right"
                                                  data-original-title="{{ translate('Character limit') }}: 20">
                                                <i class="tio-info color-A7A7A7"></i>
                                            </span><span class="tps-req">*</span>
                                        </label>
                                        <input id="hero_point_title_card_{{ $i }}" type="text" maxlength="20"
                                               name="{{ $keyPrefix }}hero_point_title_card_{{ $i }}[]"
                                               class="form-control"
                                               value="{{ $point_title?->getRawOriginal('value') ?? '' }}"
                                               placeholder="{{ translate('Enter title') }}" required>
                                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/20</span>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">

                                    @foreach ($language as $lang)
                                        @php($point_title_translate = $point_title?->translations?->first(fn ($t) => $t->locale == $lang && $t->key == $keyPrefix."hero_point_title_card_$i")?->value ?? '')
                                        <div class="d-none lang_form tps-field" id="{{ $lang }}-form-card{{ $i }}">
                                            <label for="hero_point_title_card_{{ $i }}_{{ $lang }}" class="tps-field__label">{{ translate('Title') }}
                                                ({{ strtoupper($lang) }})
                                                <span class="form-label-secondary" data-toggle="tooltip"
                                                      data-placement="right"
                                                      data-original-title="{{ translate('Character limit') }}: 20">
                                                    <i class="tio-info color-A7A7A7"></i>
                                                </span>
                                            </label>
                                            <input id="hero_point_title_card_{{ $i }}_{{ $lang }}"
                                                   type="text" maxlength="20"
                                                   name="{{ $keyPrefix }}hero_point_title_card_{{ $i }}[]"
                                                   value="{{ $point_title_translate }}"
                                                   class="form-control"
                                                   placeholder="{{ translate('Enter title') }}">
                                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/20</span>
                                        </div>
                                        <input type="hidden" name="lang[]" value="{{ $lang }}">
                                    @endforeach
                                @else
                                    <div class="tps-field">
                                        <label for="hero_point_title_card_{{ $i }}" class="tps-field__label">{{ translate('Title') }}<span class="tps-req">*</span></label>
                                        <input id="hero_point_title_card_{{ $i }}" type="text" maxlength="20"
                                               name="{{ $keyPrefix }}hero_point_title_card_{{ $i }}[]" class="form-control"
                                               value="{{ $point_title?->getRawOriginal('value') ?? '' }}"
                                               placeholder="{{ translate('Enter title') }}" required>
                                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/20</span>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">
                                @endif
                            </div>
                        </div>
                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
                            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                        </div>
                    </div>
                </form>
            </div>
        @endforeach
    </div>
</div>

@php($pointDefaults = [1 => ['title' => translate('Instant booking'), 'image' => asset('public/assets/admin/img/instant-booking.png')], 2 => ['title' => translate('Affordable fares'), 'image' => asset('public/assets/admin/img/affordable-price.png')], 3 => ['title' => translate('Live tracking'), 'image' => asset('public/assets/admin/img/live-tracking.png')]])
@php($previewRoles = ['customer' => ['label' => translate("I'm a Customer"), 'prefix' => ''], 'rider' => ['label' => translate("I'm a Rider"), 'prefix' => 'rider_']])

<div id="ride_share_hero_section" class="custom-offcanvas offcanvas-750 offcanvas-xxl-1120 d-flex flex-column justify-content-between">
    <div>
        <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
            <div class="py-1">
                <h3 class="mb-0 line--limit-1">{{ translate('Hero Section Preview') }}</h3>
            </div>
            <button type="button"
                    class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                    aria-label="{{ translate('Close') }}">
                &times;
            </button>
        </div>
        <div class="custom-offcanvas-body custom-offcanvas-body-100 p-20">
            <section class="common-section-view bg-white rounded-10 my-xl-3 mx-xl-3 p-3 p-md-4">
                <div class="rounded-10 p-3 p-md-4"
                     style="border-left:1px solid #E5E7EB; border-right:1px solid #E5E7EB;">
                    <div class="mb-3 d-flex gap-4 preview-role-tabs">
                        @foreach ($previewRoles as $previewRole => $previewMeta)
                            <button type="button"
                                    class="btn p-0 fw-semibold preview-role-tab {{ $previewRole === $role ? 'active theme-clr border-bottom border-2 pb-1' : 'text-muted' }}"
                                    data-role="{{ $previewRole }}">
                                {{ $previewMeta['label'] }}
                            </button>
                        @endforeach
                    </div>

                    @foreach ($previewRoles as $previewRole => $previewMeta)
                        @php($previewPrefix = $previewMeta['prefix'])
                        @php($previewTitle = \App\Models\DataSetting::where('type', 'react_ride_share_page')->where('key', $previewPrefix.'hero_intro_title')->first())
                        @php($previewSubTitle = \App\Models\DataSetting::where('type', 'react_ride_share_page')->where('key', $previewPrefix.'hero_intro_sub_title')->first())
                        @php($previewImage = \App\Models\DataSetting::where('type', 'react_ride_share_page')->where('key', $previewPrefix.'hero_intro_image')->first())
                        @php($previewImageUrl = $previewImage?->value ? \App\CentralLogics\Helpers::get_full_url('ride_share_hero_section', $previewImage->value, $previewImage->storage[0]?->value ?? 'public', 'aspect_1') : asset('public/assets/admin/img/ride-share-hero.png'))
                        <div class="preview-role-pane {{ $previewRole === $role ? '' : 'd-none' }}"
                             data-role-pane="{{ $previewRole }}">
                            <div class="row g-3 align-items-center">
                                <div class="col-lg-7">
                                    <h2 class="mb-2 fw-bold" style="font-size:28px; line-height:1.2;">
                                        {!! str_replace(',', ',<br>', \App\CentralLogics\Helpers::highlightWords($previewTitle?->value ?: 'Ride Anywhere, Anytime With $6amMart$', 'text-success')) !!}
                                    </h2>
                                    <p class="fs-12 text-muted mb-3" style="max-width:420px;">
                                        {{ $previewSubTitle?->value ?: translate('Experience the future of mobility. Book fast, affordable rides in just a few taps with our executive-level service and reliable driver network.') }}
                                    </p>
                                    <div class="d-flex flex-wrap gap-4 mb-3">
                                        @foreach ($pointDefaults as $i => $pointDefault)
                                            @php($previewPointStatus = \App\Models\DataSetting::where('type', 'react_ride_share_page')->where('key', $previewPrefix."hero_point_status_card_$i")->first())
                                            @continue($previewPointStatus && !$previewPointStatus->value)
                                            @php($previewPointTitle = \App\Models\DataSetting::where('type', 'react_ride_share_page')->where('key', $previewPrefix."hero_point_title_card_$i")->first())
                                            @php($previewPointImage = \App\Models\DataSetting::where('type', 'react_ride_share_page')->where('key', $previewPrefix."hero_point_image_card_$i")->first())
                                            @php($previewPointImageUrl = $previewPointImage?->value ? \App\CentralLogics\Helpers::get_full_url('ride_share_hero_section', $previewPointImage->value, $previewPointImage->storage[0]?->value ?? 'public', 'aspect_1') : $pointDefault['image'])
                                            <div class="d-flex align-items-center gap-2">
                                                @if ($previewPointImageUrl)
                                                    <img width="20" height="20" src="{{ $previewPointImageUrl }}" alt="">
                                                @endif
                                                <span class="fs-12 fw-medium">{{ $previewPointTitle?->value ?: $pointDefault['title'] }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <div class="d-flex">
                                            <img src="{{ asset('public/assets/admin/img/av-1.png') }}"
                                                 alt="" width="28" height="28"
                                                 class="rounded-circle border border-2 border-white"
                                                 style="object-fit:cover;">
                                            <img src="{{ asset('public/assets/admin/img/av-2.png') }}"
                                                 alt="" width="28" height="28"
                                                 class="rounded-circle border border-2 border-white"
                                                 style="object-fit:cover; margin-left:-10px;">
                                            <img src="{{ asset('public/assets/admin/img/av-1.png') }}"
                                                 alt="" width="28" height="28"
                                                 class="rounded-circle border border-2 border-white"
                                                 style="object-fit:cover; margin-left:-10px;">
                                        </div>
                                        <span class="fs-12 fw-semibold text-muted">+12k</span>
                                    </div>
                                    <p class="fs-12 text-muted mb-3">
                                        {{ translate('Trusted by thousands of Users worldwide') }}
                                    </p>
                                    <button type="button" class="btn btn--primary fs-12 px-3 py-2">
                                        {{ $previewRole === 'rider' ? translate('Drive With Us') : translate('Take A Ride') }}
                                        <i class="tio-arrow-forward pl-1"></i>
                                    </button>
                                </div>
                                <div class="col-lg-5 text-center">
                                    <img src="{{ $previewImageUrl }}"
                                         alt="" class="img-fluid object-contain w-100">
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</div>
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>
@endsection

@push('script_2')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.upload-file_custom').forEach(function (card) {
                var flag = card.querySelector('.image-delete-flag');
                var fileInput = card.querySelector('.single_file_input');
                var removeBtn = card.querySelector('.remove_btn');

                if (removeBtn && flag) {
                    removeBtn.addEventListener('click', function () {
                        flag.value = '1';
                    });
                }
                if (fileInput && flag) {
                    fileInput.addEventListener('change', function () {
                        flag.value = '0';
                    });
                }
            });

            document.querySelectorAll('form').forEach(function (form) {
                form.addEventListener('reset', function () {
                    form.querySelectorAll('.image-delete-flag').forEach(function (flag) {
                        flag.value = '0';
                    });
                });
            });

            var previewRoot = document.getElementById('ride_share_hero_section');
            if (previewRoot) {
                previewRoot.querySelectorAll('.preview-role-tab').forEach(function (tab) {
                    tab.addEventListener('click', function () {
                        var targetRole = tab.dataset.role;
                        previewRoot.querySelectorAll('.preview-role-tab').forEach(function (t) {
                            var isActive = t.dataset.role === targetRole;
                            t.classList.toggle('active', isActive);
                            t.classList.toggle('theme-clr', isActive);
                            t.classList.toggle('border-bottom', isActive);
                            t.classList.toggle('border-2', isActive);
                            t.classList.toggle('pb-1', isActive);
                            t.classList.toggle('text-muted', !isActive);
                        });
                        previewRoot.querySelectorAll('.preview-role-pane').forEach(function (pane) {
                            pane.classList.toggle('d-none', pane.dataset.rolePane !== targetRole);
                        });
                    });
                });
            }
        });
    </script>
@endpush
