@extends('layouts.admin.app')

@section('title', translate('Admin landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title"> <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/outline/landing.svg') }}" alt=""></span> <span>{{ translate('messages.Admin landing pages') }}</span> </h1>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
            </div>
        </div>
        <div class="js-nav-scroller hs-nav-scroller-horizontal mb-3">
            @include('admin-views.business-settings.landing-page-settings.top-menu-links.admin-landing-page-links')
        </div>
        @php($earning_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'earning_title')->first())
        @php($earning_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'earning_sub_title')->first())
        @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? [])

        @if ($language)
            <ul class="nav nav-tabs mb-3 border-0">
                <li class="nav-item">
                    <a class="nav-link lang_link active" href="#"
                        id="default-link">{{ translate('Default') }}</a>
                </li>
                @foreach (json_decode($language) as $lang)
                    <li class="nav-item">
                        <a class="nav-link lang_link" href="#"
                            id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                    </li>
                @endforeach
            </ul>
        @endif

        <form action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'earning-title') }}"
            method="POST" enctype="multipart/form-data">
            @csrf
            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-money"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Earn money') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('The heading and tagline that open the earn-money block on the landing page.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    @if ($language)
                        <div class="row g-3 lang_form" id="default-form">
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label for="earning_title" class="tps-field__label">{{ translate('Title') }}
                                        ({{ translate('Default') }})<span class="form-label-secondary"
                                            data-toggle="tooltip" data-placement="right"
                                            data-original-title="{{ translate('Character limit') }}: 40">
                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                alt="">
                                        </span>
                                        <span class="tps-req">*</span></label>
                                    <input required id="earning_title" type="text" maxlength="40"
                                        name="earning_title[]" class="form-control"
                                        value="{{ $earning_title?->getRawOriginal('value') }}"
                                        placeholder="{{ translate('Enter title') }}">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label for="sub-text" class="tps-field__label">{{ translate('Subtitle') }}
                                        ({{ translate('Default') }})<span class="form-label-secondary"
                                            data-toggle="tooltip" data-placement="right"
                                            data-original-title="{{ translate('Character limit') }}: 80">
                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                alt="">
                                        </span>
                                        <span class="tps-req">*</span></label>
                                    <input required id="sub-text" type="text" maxlength="80"
                                        name="earning_sub_title[]" class="form-control"
                                        value="{{ $earning_sub_title?->getRawOriginal('value') }}"
                                        placeholder="{{ translate('Enter subtitle') }}">
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="default">
                        @foreach (json_decode($language) as $lang)
                            <?php
                            if (isset($earning_title->translations) && count($earning_title->translations)) {
                                $earning_title_translate = [];
                                foreach ($earning_title->translations as $t) {
                                    if ($t->locale == $lang && $t->key == 'earning_title') {
                                        $earning_title_translate[$lang]['value'] = $t->value;
                                    }
                                }
                            }
                            if (isset($earning_sub_title->translations) && count($earning_sub_title->translations)) {
                                $earning_sub_title_translate = [];
                                foreach ($earning_sub_title->translations as $t) {
                                    if ($t->locale == $lang && $t->key == 'earning_sub_title') {
                                        $earning_sub_title_translate[$lang]['value'] = $t->value;
                                    }
                                }
                            }
                            ?>
                            <div class="row g-3 d-none lang_form" id="{{ $lang }}-form">
                                <div class="col-sm-6">
                                    <div class="tps-field">
                                        <label for="earning_title{{ $lang }}" class="tps-field__label">{{ translate('Title') }}
                                            ({{ strtoupper($lang) }})<span class="form-label-secondary"
                                                data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('Character limit') }}: 40">
                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                    alt="">
                                            </span></label>
                                        <input id="earning_title{{ $lang }}" type="text" maxlength="40" name="earning_title[]"
                                            class="form-control"
                                            value="{{ $earning_title_translate[$lang]['value'] ?? '' }}"
                                            placeholder="{{ translate('Enter title') }}">
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="tps-field">
                                        <label for="sub-title{{ $lang }}" class="tps-field__label">{{ translate('Subtitle') }}
                                            ({{ strtoupper($lang) }})<span class="form-label-secondary"
                                                data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('Character limit') }}: 80">
                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                    alt="">
                                            </span></label>
                                        <input id="sub-title{{ $lang }}" type="text" maxlength="80"
                                            name="earning_sub_title[]" class="form-control"
                                            value="{{ $earning_sub_title_translate[$lang]['value'] ?? '' }}"
                                            placeholder="{{ translate('Enter subtitle') }}">
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" name="lang[]" value="{{ $lang }}">
                        @endforeach
                    @else
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label for="earning-title" class="tps-field__label">{{ translate('Title') }}<span
                                            class="form-label-secondary" data-toggle="tooltip" data-placement="right"
                                            data-original-title="{{ translate('Character limit') }}: 40">
                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                alt="">
                                        </span></label>
                                    <input id="earning-title" type="text" maxlength="40" name="earning_title[]"
                                        class="form-control" value="{{ $earning_title?->getRawOriginal('value') }}"
                                        placeholder="{{ translate('Enter title') }}">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label for="earning-sub-title"
                                        class="tps-field__label">{{ translate('Subtitle') }}<span
                                            class="form-label-secondary" data-toggle="tooltip" data-placement="right"
                                            data-original-title="{{ translate('Character limit') }}: 80">
                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                alt="">
                                        </span></label>
                                    <input id="earning-sub-title" type="text" maxlength="80"
                                        name="earning_sub_title[]" class="form-control"
                                        value="{{ $earning_sub_title?->getRawOriginal('value') }}"
                                        placeholder="{{ translate('Enter subtitle') }}">
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="default">
                    @endif
                </div>
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                </div>
            </div>
        </form>

        @php($seller_app_links = \App\Models\DataSetting::where(['key' => 'seller_app_earning_links', 'type' => 'admin_landing_page'])->first())
        @php($seller_app_links = isset($seller_app_links->value) ? json_decode($seller_app_links->value, true) : null)
        @php($seller_app_earning_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'seller_app_earning_title')->first())
        @php($seller_app_earning_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'seller_app_earning_sub_title')->first())
        @php($seller_app_earning_image = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'seller_app_earning_image')->first())
        <form
            action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'earning-seller-link') }}"
            method="POST" enctype="multipart/form-data">
            @csrf
            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-shop-outlined"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Download store app section') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('The title, image and download buttons that invite vendors to the store app.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div class="tps-group">
                        <div class="row g-3">
                            <div class="col-lg-7">
                                @if ($language)
                                    <div class="lang_form default-form">
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <div class="tps-field">
                                                    <label for="seller_app_earning_title"
                                                        class="tps-field__label">{{ translate('Title') }}
                                                        ({{ translate('Default') }})<span
                                                            class="form-label-secondary" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('Character limit') }}: 30">
                                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                alt="">
                                                        </span></label>
                                                    <input id="seller_app_earning_title" type="text" maxlength="30"
                                                        name="seller_app_earning_title[]"
                                                        value="{{ $seller_app_earning_title?->getRawOriginal('value') }}"
                                                        class="form-control"
                                                        placeholder="{{ translate('Enter title') }}">
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <div class="tps-field">
                                                    <label for="seller_app_earning_sub_title"
                                                        class="tps-field__label">{{ translate('Subtitle') }}
                                                        ({{ translate('Default') }})<span
                                                            class="form-label-secondary" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('Character limit') }}: 80">
                                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                alt="">
                                                        </span></label>
                                                    <input id="seller_app_earning_sub_title" type="text" maxlength="80"
                                                        name="seller_app_earning_sub_title[]"
                                                        value="{{ $seller_app_earning_sub_title?->getRawOriginal('value') }}"
                                                        class="form-control"
                                                        placeholder="{{ translate('Enter subtitle') }}">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">
                                    @foreach (json_decode($language) as $lang)
                                        <?php
                                        if (isset($seller_app_earning_title->translations) && count($seller_app_earning_title->translations)) {
                                            $seller_app_earning_title_translate = [];
                                            foreach ($seller_app_earning_title->translations as $t) {
                                                if ($t->locale == $lang && $t->key == 'seller_app_earning_title') {
                                                    $seller_app_earning_title_translate[$lang]['value'] = $t->value;
                                                }
                                            }
                                        }
                                        if (isset($seller_app_earning_sub_title->translations) && count($seller_app_earning_sub_title->translations)) {
                                            $seller_app_earning_sub_title_translate = [];
                                            foreach ($seller_app_earning_sub_title->translations as $t) {
                                                if ($t->locale == $lang && $t->key == 'seller_app_earning_sub_title') {
                                                    $seller_app_earning_sub_title_translate[$lang]['value'] = $t->value;
                                                }
                                            }
                                        }
                                        ?>
                                        <div class="d-none lang_form" id="{{ $lang }}-form1">
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <div class="tps-field">
                                                        <label for="seller_app_earning_title{{ $lang }}"
                                                            class="tps-field__label">{{ translate('Title') }}
                                                            ({{ strtoupper($lang) }})<span class="form-label-secondary"
                                                                data-toggle="tooltip" data-placement="right"
                                                                data-original-title="{{ translate('Character limit') }}: 30">
                                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                    alt="">
                                                            </span></label>
                                                        <input id="seller_app_earning_title{{ $lang }}" type="text"
                                                            maxlength="30" name="seller_app_earning_title[]"
                                                            value="{{ $seller_app_earning_title_translate[$lang]['value'] ?? '' }}"
                                                            class="form-control"
                                                            placeholder="{{ translate('Enter title') }}">
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="tps-field">
                                                        <label for="seller_app_earning_sub_title{{ $lang }}"
                                                            class="tps-field__label">{{ translate('Subtitle') }}
                                                            ({{ strtoupper($lang) }})<span class="form-label-secondary"
                                                                data-toggle="tooltip" data-placement="right"
                                                                data-original-title="{{ translate('Character limit') }}: 80">
                                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                    alt="">
                                                            </span></label>
                                                        <input id="seller_app_earning_sub_title{{ $lang }}"
                                                            type="text" maxlength="80" name="seller_app_earning_sub_title[]"
                                                            value="{{ $seller_app_earning_sub_title_translate[$lang]['value'] ?? '' }}"
                                                            class="form-control"
                                                            placeholder="{{ translate('Enter subtitle') }}">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <input type="hidden" name="lang[]" value="{{ $lang }}">
                                    @endforeach
                                @else
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <div class="tps-field">
                                                <label for="seller_app_earning_title"
                                                    class="tps-field__label">{{ translate('Title') }}<span
                                                        class="form-label-secondary" data-toggle="tooltip"
                                                        data-placement="right"
                                                        data-original-title="{{ translate('Character limit') }}: 30">
                                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                            alt="">
                                                    </span></label>
                                                <input id="seller_app_earning_title" type="text" maxlength="30"
                                                    name="seller_app_earning_title[]" class="form-control"
                                                    value="{{ $seller_app_earning_title?->getRawOriginal('value') }}"
                                                    placeholder="{{ translate('Enter title') }}">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <div class="tps-field">
                                                <label for="seller_app_earning_sub_title"
                                                    class="tps-field__label">{{ translate('Subtitle') }}<span
                                                        class="form-label-secondary" data-toggle="tooltip"
                                                        data-placement="right"
                                                        data-original-title="{{ translate('Character limit') }}: 80">
                                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                            alt="">
                                                    </span></label>
                                                <input id="seller_app_earning_sub_title" type="text" maxlength="80"
                                                    name="seller_app_earning_sub_title[]" class="form-control"
                                                    value="{{ $seller_app_earning_sub_title?->getRawOriginal('value') }}"
                                                    placeholder="{{ translate('Enter subtitle') }}">
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">
                                @endif
                            </div>
                            <div class="col-lg-5">
                                <div class="tps-field">
                                    <label class="tps-field__label">
                                        {{ translate('messages.Image') }} <span
                                            class="text--primary">({{ translate('size') }}: 1:1)</span>
                                    </label>
                                    <label class="upload-img-3 m-0">
                                        <div class="position-relative">
                                            <div class="img">
                                                <img src="{{ \App\CentralLogics\Helpers::get_full_url('seller_app_earning_image', $seller_app_earning_image?->value ?? '', $seller_app_earning_image?->storage[0]?->value ?? 'public', 'aspect_1') }}"
                                                    data-onerror-image="{{ asset('/public/assets/admin/img/aspect-1.png') }}"
                                                    alt=""
                                                    class="img__aspect-1 min-w-187px max-w-187px onerror-image">
                                            </div>
                                            <input accept="{{ IMAGE_EXTENSION }}"
                                                class="upload-file__input single_file_input" type="file"
                                                name="image" hidden>
                                            @if (isset($seller_app_earning_image['value']))
                                                <span id="seller_app_earning_image"
                                                    class="remove_image_button remove-image dynamic-checkbox"
                                                    data-id="seller_app_earning_image"
                                                    data-image-off="{{ asset('/public/assets/admin/img/delete-confirmation.png') }}"
                                                    data-title="{{ translate('warning') }}"
                                                    data-text="<p>{{ translate('Are you sure you want to remove this image?') }}</p>">
                                                    <i class="tio-clear"></i></span>
                                            @endif
                                        </div>
                                    </label>
                                    <span class="tps-field__hint">{{ IMAGE_FORMAT . ' ' . 'Less Than 2MB' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="tps-field">
                                    <label class="tps-field__label">
                                        <img src="{{ asset('public/assets/admin/img/playstore.png') }}" alt="">
                                        {{ translate('Play Store button') }}
                                        <span class="input-label-secondary text--title" data-toggle="tooltip"
                                            data-placement="right"
                                            data-original-title="{{ translate('When disabled, the Play Store download button will be hidden from the landing page') }}">
                                            <i class="tio-info-outined"></i>
                                        </span>
                                    </label>
                                    <label class="toggle-switch toggle-switch-sm h--45px d-flex justify-content-between align-items-center border rounded px-3 form-control mb-2">
                                        <span class="pr-1 line--limit-1 text-title">{{ translate('Download link') }}</span>
                                        <input type="checkbox" name="playstore_url_status"
                                            data-id="play-store-seller-status" data-type="toggle"
                                            data-image-on='{{ asset('/public/assets/admin/img/modal') }}/play-store-on.png'
                                            data-image-off="{{ asset('/public/assets/admin/img/modal') }}/play-store-off.png"
                                            data-title-on="{{ translate('Want to enable the Play Store button for Store App?') }}"
                                            data-title-off="{{ translate('Want to disable the Play Store button for Store App?') }}"
                                            data-text-on="<p>{{ translate('If enabled, the Store app download button will be visible on the Landing page.') }}</p>"
                                            data-text-off="<p>{{ translate('If disabled, this button will be hidden from the landing page.') }}</p>"
                                            id="play-store-seller-status"
                                            class="status toggle-switch-input dynamic-checkbox-toggle"
                                            value="1"
                                            {{ isset($seller_app_links) && $seller_app_links['playstore_url_status'] ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text mb-0">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                    @include(
                                        'admin-views.business-settings.landing-page-settings.partials._app-download-link-status',
                                        [
                                            'isConfigured' => \App\CentralLogics\Helpers::get_business_settings(
                                                'app_url_android_store'),
                                        ]
                                    )
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="tps-field">
                                    <label class="tps-field__label">
                                        <img src="{{ asset('public/assets/admin/img/ios.png') }}" alt="">
                                        {{ translate('App Store button') }}
                                        <span class="input-label-secondary text--title" data-toggle="tooltip"
                                            data-placement="right"
                                            data-original-title="{{ translate('When disabled, the App Store download button will be hidden from the landing page') }}">
                                            <i class="tio-info-outined"></i>
                                        </span>
                                    </label>
                                    <label class="toggle-switch toggle-switch-sm h--45px d-flex justify-content-between align-items-center border rounded px-3 form-control mb-2">
                                        <span class="pr-1 line--limit-1 text-title">{{ translate('Download link') }}</span>
                                        <input type="checkbox" name="apple_store_url_status"
                                            data-id="apple-seller-status" data-type="toggle"
                                            data-image-on='{{ asset('/public/assets/admin/img/modal') }}/apple-on.png'
                                            data-image-off="{{ asset('/public/assets/admin/img/modal') }}/apple-off.png"
                                            data-title-on="{{ translate('Want to enable the App Store button for Store App?') }}"
                                            data-title-off="{{ translate('Want to disable the App Store button for store app?') }}"
                                            data-text-on="<p>{{ translate('If enabled, the Store app download button will be visible on the Landing page.') }}</p>"
                                            data-text-off="<p>{{ translate('If disabled, this button will be hidden from the landing page.') }}</p>"
                                            id="apple-seller-status"
                                            class="status toggle-switch-input dynamic-checkbox-toggle"
                                            value="1"
                                            {{ isset($seller_app_links) && $seller_app_links['apple_store_url_status'] ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text mb-0">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                    @include(
                                        'admin-views.business-settings.landing-page-settings.partials._app-download-link-status',
                                        [
                                            'isConfigured' => \App\CentralLogics\Helpers::get_business_settings(
                                                'app_url_ios_store'),
                                        ]
                                    )
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                </div>
            </div>
        </form>
        <form id="seller_app_earning_image_form" action="{{ route('admin.remove_image') }}" method="post">
            @csrf
            <input type="hidden" name="id" value="{{ $seller_app_earning_image?->id }}">
            <input type="hidden" name="model_name" value="DataSetting">
            <input type="hidden" name="image_path" value="seller_app_earning_image">
            <input type="hidden" name="field_name" value="value">
        </form>

        @php($dm_app_links = \App\Models\DataSetting::where(['key' => 'dm_app_earning_links', 'type' => 'admin_landing_page'])->first())
        @php($dm_app_links = isset($dm_app_links->value) ? json_decode($dm_app_links->value, true) : null)
        @php($dm_app_earning_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'dm_app_earning_title')->first())
        @php($dm_app_earning_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'dm_app_earning_sub_title')->first())
        @php($dm_app_earning_image = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'dm_app_earning_image')->first())
        <form
            action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'earning-dm-link') }}"
            method="POST" enctype="multipart/form-data">
            @csrf
            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-bike"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Deliveryman app download section') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('The title, image and download buttons that invite people to deliver with the deliveryman app.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div class="tps-group">
                        <div class="row g-3">
                            <div class="col-lg-7">
                                @if ($language)
                                    <div class="lang_form default-form">
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <div class="tps-field">
                                                    <label for="dm_app_earning_title"
                                                        class="tps-field__label">{{ translate('Title') }}
                                                        ({{ translate('Default') }})<span
                                                            class="form-label-secondary" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('Character limit') }}: 30">
                                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                alt="">
                                                        </span></label>
                                                    <input id="dm_app_earning_title" type="text" maxlength="30"
                                                        name="dm_app_earning_title[]"
                                                        value="{{ $dm_app_earning_title?->getRawOriginal('value') }}"
                                                        class="form-control"
                                                        placeholder="{{ translate('Enter title') }}">
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <div class="tps-field">
                                                    <label for="dm_app_earning_sub_title"
                                                        class="tps-field__label">{{ translate('Subtitle') }}
                                                        ({{ translate('Default') }})<span
                                                            class="form-label-secondary" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('Character limit') }}: 80">
                                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                alt="">
                                                        </span></label>
                                                    <input id="dm_app_earning_sub_title" type="text" maxlength="80"
                                                        name="dm_app_earning_sub_title[]"
                                                        value="{{ $dm_app_earning_sub_title?->getRawOriginal('value') }}"
                                                        class="form-control"
                                                        placeholder="{{ translate('Enter subtitle') }}">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">
                                    @foreach (json_decode($language) as $lang)
                                        <?php
                                        if (isset($dm_app_earning_title->translations) && count($dm_app_earning_title->translations)) {
                                            $dm_app_earning_title_translate = [];
                                            foreach ($dm_app_earning_title->translations as $t) {
                                                if ($t->locale == $lang && $t->key == 'dm_app_earning_title') {
                                                    $dm_app_earning_title_translate[$lang]['value'] = $t->value;
                                                }
                                            }
                                        }
                                        if (isset($dm_app_earning_sub_title->translations) && count($dm_app_earning_sub_title->translations)) {
                                            $dm_app_earning_sub_title_translate = [];
                                            foreach ($dm_app_earning_sub_title->translations as $t) {
                                                if ($t->locale == $lang && $t->key == 'dm_app_earning_sub_title') {
                                                    $dm_app_earning_sub_title_translate[$lang]['value'] = $t->value;
                                                }
                                            }
                                        }
                                        ?>
                                        <div class="d-none lang_form" id="{{ $lang }}-form2">
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <div class="tps-field">
                                                        <label for="dm_app_earning_title{{ $lang }}"
                                                            class="tps-field__label">{{ translate('Title') }}
                                                            ({{ strtoupper($lang) }})<span class="form-label-secondary"
                                                                data-toggle="tooltip" data-placement="right"
                                                                data-original-title="{{ translate('Character limit') }}: 30">
                                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                    alt="">
                                                            </span></label>
                                                        <input id="dm_app_earning_title{{ $lang }}" type="text"
                                                            maxlength="30" name="dm_app_earning_title[]"
                                                            value="{{ $dm_app_earning_title_translate[$lang]['value'] ?? '' }}"
                                                            class="form-control"
                                                            placeholder="{{ translate('Enter title') }}">
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="tps-field">
                                                        <label for="dm_app_earning_sub_title{{ $lang }}"
                                                            class="tps-field__label">{{ translate('Subtitle') }}
                                                            ({{ strtoupper($lang) }})<span class="form-label-secondary"
                                                                data-toggle="tooltip" data-placement="right"
                                                                data-original-title="{{ translate('Character limit') }}: 80">
                                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                    alt="">
                                                            </span></label>
                                                        <input id="dm_app_earning_sub_title{{ $lang }}" type="text"
                                                            maxlength="80" name="dm_app_earning_sub_title[]"
                                                            value="{{ $dm_app_earning_sub_title_translate[$lang]['value'] ?? '' }}"
                                                            class="form-control"
                                                            placeholder="{{ translate('Enter subtitle') }}">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <input type="hidden" name="lang[]" value="{{ $lang }}">
                                    @endforeach
                                @else
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <div class="tps-field">
                                                <label for="dm_app_earning_title"
                                                    class="tps-field__label">{{ translate('Title') }}<span
                                                        class="form-label-secondary" data-toggle="tooltip"
                                                        data-placement="right"
                                                        data-original-title="{{ translate('Character limit') }}: 30">
                                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                            alt="">
                                                    </span></label>
                                                <input id="dm_app_earning_title" type="text" maxlength="30"
                                                    name="dm_app_earning_title[]" class="form-control"
                                                    value="{{ $dm_app_earning_title?->getRawOriginal('value') }}"
                                                    placeholder="{{ translate('Enter title') }}">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <div class="tps-field">
                                                <label for="dm_app_earning_sub_title"
                                                    class="tps-field__label">{{ translate('Subtitle') }}<span
                                                        class="form-label-secondary" data-toggle="tooltip"
                                                        data-placement="right"
                                                        data-original-title="{{ translate('Character limit') }}: 80">
                                                        <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                            alt="">
                                                    </span></label>
                                                <input id="dm_app_earning_sub_title" type="text" maxlength="80"
                                                    name="dm_app_earning_sub_title[]" class="form-control"
                                                    value="{{ $dm_app_earning_sub_title?->getRawOriginal('value') }}"
                                                    placeholder="{{ translate('Enter subtitle') }}">
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">
                                @endif
                            </div>
                            <div class="col-lg-5">
                                <div class="tps-field">
                                    <label class="tps-field__label">
                                        {{ translate('messages.Image') }} <span
                                            class="text--primary">({{ translate('size') }}: 1:1)</span>
                                    </label>
                                    <label class="upload-img-3 m-0">
                                        <div class="position-relative">
                                            <div class="img">
                                                <img src="{{ \App\CentralLogics\Helpers::get_full_url('dm_app_earning_image', $dm_app_earning_image?->value ?? '', $dm_app_earning_image?->storage[0]?->value ?? 'public', 'aspect_1') }}"
                                                    data-onerror-image="{{ asset('/public/assets/admin/img/aspect-1.png') }}"
                                                    alt=""
                                                    class="img__aspect-1 min-w-187px max-w-187px onerror-image">
                                            </div>
                                            <input accept="{{ IMAGE_EXTENSION }}"
                                                class="upload-file__input single_file_input" type="file"
                                                name="image" hidden>
                                            @if (isset($dm_app_earning_image['value']))
                                                <span id="dm_app_earning_image"
                                                    class="remove_image_button remove-image dynamic-checkbox"
                                                    data-id="dm_app_earning_image"
                                                    data-image-off="{{ asset('/public/assets/admin/img/delete-confirmation.png') }}"
                                                    data-title="{{ translate('warning') }}"
                                                    data-text="<p>{{ translate('Are you sure you want to remove this image?') }}</p>">
                                                    <i class="tio-clear"></i></span>
                                            @endif
                                        </div>
                                    </label>
                                    <span class="tps-field__hint">{{ IMAGE_FORMAT . ' ' . 'Less Than 2MB' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="tps-group">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="tps-field">
                                    <label class="tps-field__label">
                                        <img src="{{ asset('public/assets/admin/img/playstore.png') }}" alt="">
                                        {{ translate('Play Store button') }}
                                        <span class="input-label-secondary text--title" data-toggle="tooltip"
                                            data-placement="right"
                                            data-original-title="{{ translate('When disabled, the Play Store download button will be hidden from the landing page') }}">
                                            <i class="tio-info-outined"></i>
                                        </span>
                                    </label>
                                    <label class="toggle-switch toggle-switch-sm h--45px d-flex justify-content-between align-items-center border rounded px-3 form-control mb-2">
                                        <span class="pr-1 line--limit-1 text-title">{{ translate('Download link') }}</span>
                                        <input type="checkbox" name="playstore_url_status"
                                            data-id="play-store-dm-status" data-type="toggle"
                                            data-image-on="{{ asset('/public/assets/admin/img/modal/play-store-on.png') }}"
                                            data-image-off="{{ asset('/public/assets/admin/img/modal/play-store-off.png') }}"
                                            data-title-on="{{ translate('Want to enable the Play Store button for Deliveryman App?') }}"
                                            data-title-off="{{ translate('Want to disable the Play Store button for Deliveryman App?') }}"
                                            data-text-on="<p>{{ translate('If enabled, the Deliveryman app download button will be visible on the Landing page.') }}</p>"
                                            data-text-off="<p>{{ translate('If disabled, this button will be hidden from the landing page.') }}</p>"
                                            id="play-store-dm-status"
                                            class="status toggle-switch-input dynamic-checkbox-toggle"
                                            value="1"
                                            {{ isset($dm_app_links) && $dm_app_links['playstore_url_status'] ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text mb-0">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                    @include(
                                        'admin-views.business-settings.landing-page-settings.partials._app-download-link-status',
                                        [
                                            'isConfigured' => \App\CentralLogics\Helpers::get_business_settings(
                                                'app_url_android_deliveryman'),
                                        ]
                                    )
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="tps-field">
                                    <label class="tps-field__label">
                                        <img src="{{ asset('public/assets/admin/img/ios.png') }}" alt="">
                                        {{ translate('App Store button') }}
                                        <span class="input-label-secondary text--title" data-toggle="tooltip"
                                            data-placement="right"
                                            data-original-title="{{ translate('When disabled, the App Store download button will be hidden from the landing page') }}">
                                            <i class="tio-info-outined"></i>
                                        </span>
                                    </label>
                                    <label class="toggle-switch toggle-switch-sm h--45px d-flex justify-content-between align-items-center border rounded px-3 form-control mb-2">
                                        <span class="pr-1 line--limit-1 text-title">{{ translate('Download link') }}</span>
                                        <input type="checkbox" name="apple_store_url_status"
                                            data-id="apple-dm-status" data-type="toggle"
                                            data-image-on="{{ asset('/public/assets/admin/img/modal/apple-on.png') }}"
                                            data-image-off="{{ asset('/public/assets/admin/img/modal/apple-off.png') }}"
                                            data-title-on="{{ translate('Want to enable the App Store button for Deliveryman App?') }}"
                                            data-title-off="{{ translate('Want to disable the App Store button for Deliveryman App?') }}"
                                            data-text-on="<p>{{ translate('If enabled, the Deliveryman app download button will be visible on the Landing page.') }}</p>"
                                            data-text-off="<p>{{ translate('If disabled, this button will be hidden from the landing page.') }}</p>"
                                            id="apple-dm-status"
                                            class="status toggle-switch-input dynamic-checkbox-toggle"
                                            value="1"
                                            {{ isset($dm_app_links) && $dm_app_links['apple_store_url_status'] ? 'checked' : '' }}>
                                        <span class="toggle-switch-label text mb-0">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                    @include(
                                        'admin-views.business-settings.landing-page-settings.partials._app-download-link-status',
                                        [
                                            'isConfigured' => \App\CentralLogics\Helpers::get_business_settings(
                                                'app_url_ios_deliveryman'),
                                        ]
                                    )
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                </div>
            </div>
        </form>
        <form id="dm_app_earning_image_form" action="{{ route('admin.remove_image') }}" method="post">
            @csrf
            <input type="hidden" name="id" value="{{ $dm_app_earning_image?->id }}">
            <input type="hidden" name="model_name" value="DataSetting">
            <input type="hidden" name="image_path" value="dm_app_earning_image">
            <input type="hidden" name="field_name" value="value">
        </form>

        @if (addon_published_status('RideShare'))
            @php($rider_app_links = \App\Models\DataSetting::where(['key' => 'rider_app_earning_links', 'type' => 'admin_landing_page'])->first())
            @php($rider_app_links = isset($rider_app_links->value) ? json_decode($rider_app_links->value, true) : null)
            @php($rider_app_earning_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'rider_app_earning_title')->first())
            @php($rider_app_earning_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'rider_app_earning_sub_title')->first())
            @php($rider_app_earning_image = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'admin_landing_page')->where('key', 'rider_app_earning_image')->first())
            <form
                action="{{ route('admin.business-settings.admin-landing-page-settings-update', 'earning-rider-link') }}"
                method="POST" enctype="multipart/form-data">
                @csrf
                <div class="tps-card mb-3">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-car"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Download rider app section') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The title, image and download buttons that invite drivers to the rider app.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="tps-group">
                            <div class="row g-3">
                                <div class="col-lg-7">
                                    @if ($language)
                                        <div class="lang_form default-form">
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <div class="tps-field">
                                                        <label for="rider_app_earning_title"
                                                            class="tps-field__label">{{ translate('Title') }}
                                                            ({{ translate('Default') }})<span
                                                                class="form-label-secondary" data-toggle="tooltip"
                                                                data-placement="right"
                                                                data-original-title="{{ translate('Character limit') }}: 30">
                                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                    alt="">
                                                            </span></label>
                                                        <input id="rider_app_earning_title" type="text" maxlength="30"
                                                            name="rider_app_earning_title[]"
                                                            value="{{ $rider_app_earning_title?->getRawOriginal('value') }}"
                                                            class="form-control"
                                                            placeholder="{{ translate('Enter title') }}">
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="tps-field">
                                                        <label for="rider_app_earning_sub_title"
                                                            class="tps-field__label">{{ translate('Subtitle') }}
                                                            ({{ translate('Default') }})<span
                                                                class="form-label-secondary" data-toggle="tooltip"
                                                                data-placement="right"
                                                                data-original-title="{{ translate('Character limit') }}: 80">
                                                                <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                    alt="">
                                                            </span></label>
                                                        <input id="rider_app_earning_sub_title" type="text" maxlength="80"
                                                            name="rider_app_earning_sub_title[]"
                                                            value="{{ $rider_app_earning_sub_title?->getRawOriginal('value') }}"
                                                            class="form-control"
                                                            placeholder="{{ translate('Enter subtitle') }}">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <input type="hidden" name="lang[]" value="default">
                                        @foreach (json_decode($language) as $lang)
                                            <?php
                                            if (isset($rider_app_earning_title->translations) && count($rider_app_earning_title->translations)) {
                                                $rider_app_earning_title_translate = [];
                                                foreach ($rider_app_earning_title->translations as $t) {
                                                    if ($t->locale == $lang && $t->key == 'rider_app_earning_title') {
                                                        $rider_app_earning_title_translate[$lang]['value'] = $t->value;
                                                    }
                                                }
                                            }
                                            if (isset($rider_app_earning_sub_title->translations) && count($rider_app_earning_sub_title->translations)) {
                                                $rider_app_earning_sub_title_translate = [];
                                                foreach ($rider_app_earning_sub_title->translations as $t) {
                                                    if ($t->locale == $lang && $t->key == 'rider_app_earning_sub_title') {
                                                        $rider_app_earning_sub_title_translate[$lang]['value'] = $t->value;
                                                    }
                                                }
                                            }
                                            ?>
                                            <div class="d-none lang_form" id="{{ $lang }}-form3">
                                                <div class="row g-3">
                                                    <div class="col-12">
                                                        <div class="tps-field">
                                                            <label for="rider_app_earning_title{{ $lang }}"
                                                                class="tps-field__label">{{ translate('Title') }}
                                                                ({{ strtoupper($lang) }})<span
                                                                    class="form-label-secondary" data-toggle="tooltip"
                                                                    data-placement="right"
                                                                    data-original-title="{{ translate('Character limit') }}: 30">
                                                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                        alt="">
                                                                </span></label>
                                                            <input id="rider_app_earning_title{{ $lang }}" type="text"
                                                                maxlength="30" name="rider_app_earning_title[]"
                                                                value="{{ $rider_app_earning_title_translate[$lang]['value'] ?? '' }}"
                                                                class="form-control"
                                                                placeholder="{{ translate('Enter title') }}">
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="tps-field">
                                                            <label for="rider_app_earning_sub_title{{ $lang }}"
                                                                class="tps-field__label">{{ translate('Subtitle') }}
                                                                ({{ strtoupper($lang) }})<span
                                                                    class="form-label-secondary" data-toggle="tooltip"
                                                                    data-placement="right"
                                                                    data-original-title="{{ translate('Character limit') }}: 80">
                                                                    <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                        alt="">
                                                                </span></label>
                                                            <input id="rider_app_earning_sub_title{{ $lang }}"
                                                                type="text" maxlength="80" name="rider_app_earning_sub_title[]"
                                                                value="{{ $rider_app_earning_sub_title_translate[$lang]['value'] ?? '' }}"
                                                                class="form-control"
                                                                placeholder="{{ translate('Enter subtitle') }}">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <input type="hidden" name="lang[]" value="{{ $lang }}">
                                        @endforeach
                                    @else
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <div class="tps-field">
                                                    <label for="rider_app_earning_title"
                                                        class="tps-field__label">{{ translate('Title') }}<span
                                                            class="form-label-secondary" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('Character limit') }}: 30">
                                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                alt="">
                                                        </span></label>
                                                    <input id="rider_app_earning_title" type="text" maxlength="30"
                                                        name="rider_app_earning_title[]" class="form-control"
                                                        value="{{ $rider_app_earning_title?->getRawOriginal('value') }}"
                                                        placeholder="{{ translate('Enter title') }}">
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <div class="tps-field">
                                                    <label for="rider_app_earning_sub_title"
                                                        class="tps-field__label">{{ translate('Subtitle') }}<span
                                                            class="form-label-secondary" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('Character limit') }}: 80">
                                                            <img src="{{ asset('public/assets/admin/img/info-circle.svg') }}"
                                                                alt="">
                                                        </span></label>
                                                    <input id="rider_app_earning_sub_title" type="text" maxlength="80"
                                                        name="rider_app_earning_sub_title[]" class="form-control"
                                                        value="{{ $rider_app_earning_sub_title?->getRawOriginal('value') }}"
                                                        placeholder="{{ translate('Enter subtitle') }}">
                                                </div>
                                            </div>
                                        </div>
                                        <input type="hidden" name="lang[]" value="default">
                                    @endif
                                </div>
                                <div class="col-lg-5">
                                    <div class="tps-field">
                                        <label class="tps-field__label">
                                            {{ translate('messages.Image') }} <span
                                                class="text--primary">({{ translate('size') }}: 1:1)</span>
                                        </label>
                                        <label class="upload-img-3 m-0">
                                            <div class="position-relative">
                                                <div class="img">
                                                    <img src="{{ \App\CentralLogics\Helpers::get_full_url('rider_app_earning_image', $rider_app_earning_image?->value ?? '', $rider_app_earning_image?->storage[0]?->value ?? 'public', 'aspect_1') }}"
                                                        data-onerror-image="{{ asset('/public/assets/admin/img/aspect-1.png') }}"
                                                        alt=""
                                                        class="img__aspect-1 min-w-187px max-w-187px onerror-image">
                                                </div>
                                                <input accept="{{ IMAGE_EXTENSION }}"
                                                    class="upload-file__input single_file_input" type="file"
                                                    name="image" hidden>
                                                @if (isset($rider_app_earning_image['value']))
                                                    <span id="rider_app_earning_image"
                                                        class="remove_image_button remove-image dynamic-checkbox"
                                                        data-id="rider_app_earning_image"
                                                        data-image-off="{{ asset('/public/assets/admin/img/delete-confirmation.png') }}"
                                                        data-title="{{ translate('warning') }}"
                                                        data-text="<p>{{ translate('Are you sure you want to remove this image?') }}</p>">
                                                        <i class="tio-clear"></i></span>
                                                @endif
                                            </div>
                                        </label>
                                        <span class="tps-field__hint">{{ IMAGE_FORMAT . ' ' . 'Less Than 2MB' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="tps-group">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="tps-field">
                                        <label class="tps-field__label">
                                            <img src="{{ asset('public/assets/admin/img/playstore.png') }}" alt="">
                                            {{ translate('Play Store button') }}
                                            <span class="input-label-secondary text--title"
                                                data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('When disabled, the Play Store download button will be hidden from the landing page') }}">
                                                <i class="tio-info-outined"></i>
                                            </span>
                                        </label>
                                        <label class="toggle-switch toggle-switch-sm h--45px d-flex justify-content-between align-items-center border rounded px-3 form-control mb-2">
                                            <span class="pr-1 line--limit-1 text-title">{{ translate('Download link') }}</span>
                                            <input type="checkbox" name="playstore_url_status"
                                                data-id="play-store-rider-status" data-type="toggle"
                                                data-image-on="{{ asset('/public/assets/admin/img/modal/play-store-on.png') }}"
                                                data-image-off="{{ asset('/public/assets/admin/img/modal/play-store-off.png') }}"
                                                data-title-on="{{ translate('Want to enable the Play Store button for Rider App?') }}"
                                                data-title-off="{{ translate('Want to disable the Play Store button for Rider App?') }}"
                                                data-text-on="<p>{{ translate('If enabled, the Rider app download button will be visible on the Landing page.') }}</p>"
                                                data-text-off="<p>{{ translate('If disabled, this button will be hidden from the landing page.') }}</p>"
                                                id="play-store-rider-status"
                                                class="status toggle-switch-input dynamic-checkbox-toggle"
                                                value="1"
                                                {{ data_get($rider_app_links, 'playstore_url_status') ? 'checked' : '' }}>
                                            <span class="toggle-switch-label text mb-0">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                        </label>
                                        @include(
                                            'admin-views.business-settings.landing-page-settings.partials._app-download-link-status',
                                            [
                                                'isConfigured' => \App\CentralLogics\Helpers::get_business_settings(
                                                    'app_url_android_rider'),
                                            ]
                                        )
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="tps-field">
                                        <label class="tps-field__label">
                                            <img src="{{ asset('public/assets/admin/img/ios.png') }}" alt="">
                                            {{ translate('App Store button') }}
                                            <span class="input-label-secondary text--title"
                                                data-toggle="tooltip" data-placement="right"
                                                data-original-title="{{ translate('When disabled, the App Store download button will be hidden from the landing page') }}">
                                                <i class="tio-info-outined"></i>
                                            </span>
                                        </label>
                                        <label class="toggle-switch toggle-switch-sm h--45px d-flex justify-content-between align-items-center border rounded px-3 form-control mb-2">
                                            <span class="pr-1 line--limit-1 text-title">{{ translate('Download link') }}</span>
                                            <input type="checkbox" name="apple_store_url_status"
                                                data-id="apple-rider-status" data-type="toggle"
                                                data-image-on="{{ asset('/public/assets/admin/img/modal/apple-on.png') }}"
                                                data-image-off="{{ asset('/public/assets/admin/img/modal/apple-off.png') }}"
                                                data-title-on="{{ translate('Want to enable the App Store button for Rider App?') }}"
                                                data-title-off="{{ translate('Want to disable the App Store button for Rider App?') }}"
                                                data-text-on="<p>{{ translate('If enabled, the Rider app download button will be visible on the Landing page.') }}</p>"
                                                data-text-off="<p>{{ translate('If disabled, this button will be hidden from the landing page.') }}</p>"
                                                id="apple-rider-status"
                                                class="status toggle-switch-input dynamic-checkbox-toggle"
                                                value="1"
                                                {{ data_get($rider_app_links, 'apple_store_url_status') ? 'checked' : '' }}>
                                            <span class="toggle-switch-label text mb-0">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                        </label>
                                        @include(
                                            'admin-views.business-settings.landing-page-settings.partials._app-download-link-status',
                                            [
                                                'isConfigured' => \App\CentralLogics\Helpers::get_business_settings(
                                                    'app_url_ios_rider'),
                                            ]
                                        )
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="tps-card__foot">
                        <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                    </div>
                </div>
            </form>
            <form id="rider_app_earning_image_form" action="{{ route('admin.remove_image') }}" method="post">
                @csrf
                <input type="hidden" name="id" value="{{ $rider_app_earning_image?->id }}">
                <input type="hidden" name="model_name" value="DataSetting">
                <input type="hidden" name="image_path" value="rider_app_earning_image">
                <input type="hidden" name="field_name" value="value">
            </form>
        @endif
    </div>
    @include('admin-views.business-settings.landing-page-settings.partial.how-it-work')
@endsection
