@extends('layouts.admin.app')

@section('title', translate('React landing page'))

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

    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-star-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Hero Section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('See how this section will look to customers.') }}</p>
            </div>
            <div class="tps-card__aside">
                <button type="button" class="btn btn-outline-primary offcanvas-trigger" data-target="#hero_section">
                    <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                </button>
            </div>
        </div>
    </div>

            <form action="{{ route('admin.business-settings.react-landing-page-settings-update', 'header-section') }}"
                method="POST" enctype="multipart/form-data">
                @csrf
                <div class="tps-card mb-3">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-text"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Intro Section') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The headline, sub-heading and tag line that open the page.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div>
                            @php($header_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'header_title')->first())
                            @php($header_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'header_sub_title')->first())
                            @php($header_tag_line = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'header_tag_line')->first())
                            @php($header_icon = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'header_icon')->first())
                            @php($header_banner = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'header_banner')->first())
                            @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
                            @if($language)
                                <ul class="nav nav-tabs mb-3 border-0">
                                    <li class="nav-item">
                                        <a class="nav-link lang_link active" href="#"
                                            id="default-link">{{translate('Default')}}</a>
                                    </li>
                                    @foreach (json_decode($language) as $lang)
                                        <li class="nav-item">
                                            <a class="nav-link lang_link" href="#"
                                                id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="row g-4">
                                <div class="col-md-12">
                                    <div class="row g-3">
                                        @if ($language)
                                            <div class="col-12 lang_form default-form">
                                                <div class="mb-2">
                                                    <label for="header_title"
                                                        class="tps-field__label">{{translate('Title')}}({{ translate('Default') }})<span
                                                            class="form-label-secondary" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('This is the main website headline, keep it short and impactful.') }} {{ translate('Character limit') }}: 50">
                                                            <i class="tio-info color-A7A7A7"></i>
                                                        </span>
                                                         <span class="tps-req">*</span>
                                                    </label>
                                                    <input id="header_title" type="text" maxlength="50"
                                                        name="header_title[]"
                                                        value="{{ $header_title?->getRawOriginal('value') ?? '' }}"
                                                        class="form-control"
                                                        placeholder="{{translate('Enter title')}}">
                                                    <span
                                                        class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                                </div>
                                                <div class="mb-2">
                                                    <label for="header_sub_title"
                                                        class="tps-field__label">{{translate('Sub Title')}}({{ translate('Default') }})<span
                                                            class="form-label-secondary" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('Character limit') }}: 120">
                                                            <i class="tio-info color-A7A7A7"></i>
                                                        </span>
                                                        <span class="tps-req">*</span>
                                                    </label>
                                                    <input id="header_sub_title" type="text" maxlength="120"
                                                        name="header_sub_title[]"
                                                        value="{{ $header_sub_title?->getRawOriginal('value') ?? '' }}"
                                                        class="form-control"
                                                        placeholder="{{translate('Enter subtitle')}}">
                                                    <span
                                                        class="text-right text-counting color-A7A7A7 d-block mt-1">0/120</span>
                                                </div>
                                                <div class="mb-0">
                                                    <label for="header_tag_line"
                                                        class="tps-field__label">{{translate('Tag Line')}}({{ translate('Default') }})<span
                                                            class="form-label-secondary" data-toggle="tooltip"
                                                            data-placement="right"
                                                            data-original-title="{{ translate('Character limit') }}: 120">
                                                            <i class="tio-info color-A7A7A7"></i>
                                                        </span></label>
                                                    <input id="header_tag_line" type="text" maxlength="120"
                                                        name="header_tag_line[]"
                                                        value="{{ $header_tag_line?->getRawOriginal('value') ?? '' }}"
                                                        class="form-control"
                                                        placeholder="{{translate('messages.Tag Line')}}">
                                                    <span
                                                        class="text-right text-counting color-A7A7A7 d-block mt-1">0/120</span>
                                                </div>
                                            </div>
                                            <input type="hidden" name="lang[]" value="default">
                                            @foreach(json_decode($language) as $lang)
                                                                                <?php
                                                if (isset($header_title->translations) && count($header_title->translations)) {
                                                    $header_title_translate = [];
                                                    foreach ($header_title->translations as $t) {
                                                        if ($t->locale == $lang && $t->key == 'header_title') {
                                                            $header_title_translate[$lang]['value'] = $t->value;
                                                        }
                                                    }

                                                }
                                                if (isset($header_sub_title->translations) && count($header_sub_title->translations)) {
                                                    $header_sub_title_translate = [];
                                                    foreach ($header_sub_title->translations as $t) {
                                                        if ($t->locale == $lang && $t->key == 'header_sub_title') {
                                                            $header_sub_title_translate[$lang]['value'] = $t->value;
                                                        }
                                                    }

                                                }
                                                if (isset($header_tag_line->translations) && count($header_tag_line->translations)) {
                                                    $header_tag_line_translate = [];
                                                    foreach ($header_tag_line->translations as $t) {
                                                        if ($t->locale == $lang && $t->key == 'header_tag_line') {
                                                            $header_tag_line_translate[$lang]['value'] = $t->value;
                                                        }
                                                    }

                                                }

                                                                                                                            ?>
                                                                                <div class="col-12 d-none lang_form" id="{{$lang}}-form">
                                                                                    <div class="mb-2">
                                                                                        <label for="header_title{{$lang}}"
                                                                                            class="tps-field__label">{{translate('Title')}}({{strtoupper($lang)}})<span
                                                                                                class="form-label-secondary" data-toggle="tooltip"
                                                                                                data-placement="right"
                                                                                                data-original-title="{{ translate('This is the main website headline, keep it short and impactful.') }} {{ translate('Character limit') }}: 50">
                                                                                                <i class="tio-info color-A7A7A7"></i>
                                                                                            </span></label>
                                                                                        <input id="header_title{{$lang}}" type="text" maxlength="50"
                                                                                            name="header_title[]"
                                                                                            value="{{ $header_title_translate[$lang]['value'] ?? '' }}"
                                                                                            class="form-control"
                                                                                            placeholder="{{translate('Enter title')}}">
                                                                                        <span
                                                                                            class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                                                                    </div>
                                                                                    <div class="mb-2">
                                                                                        <label for="header_sub_title{{$lang}}"
                                                                                            class="tps-field__label">{{translate('Sub Title')}}({{strtoupper($lang)}})<span
                                                                                                class="form-label-secondary" data-toggle="tooltip"
                                                                                                data-placement="right"
                                                                                                data-original-title="{{ translate('Character limit') }}: 120">
                                                                                                <i class="tio-info color-A7A7A7"></i>
                                                                                            </span></label>
                                                                                        <input id="header_sub_title{{$lang}}" type="text" maxlength="120"
                                                                                            name="header_sub_title[]"
                                                                                            value="{{ $header_sub_title_translate[$lang]['value'] ?? '' }}"
                                                                                            class="form-control"
                                                                                            placeholder="{{translate('Enter subtitle')}}">
                                                                                        <span
                                                                                            class="text-right text-counting color-A7A7A7 d-block mt-1">0/120</span>
                                                                                    </div>
                                                                                    <div class="mb-0">
                                                                                        <label for="header_tag_line{{$lang}}"
                                                                                            class="tps-field__label">{{translate('Tag Line')}}({{strtoupper($lang)}})<span
                                                                                                class="form-label-secondary" data-toggle="tooltip"
                                                                                                data-placement="right"
                                                                                                data-original-title="{{ translate('Character limit') }}: 120">
                                                                                                <i class="tio-info color-A7A7A7"></i>
                                                                                            </span></label>
                                                                                        <input id="header_tag_line{{$lang}}" type="text" maxlength="120"
                                                                                            name="header_tag_line[]"
                                                                                            value="{{ $header_tag_line_translate[$lang]['value'] ?? '' }}"
                                                                                            class="form-control"
                                                                                            placeholder="{{translate('messages.Tag Line')}}">
                                                                                        <span
                                                                                            class="text-right text-counting color-A7A7A7 d-block mt-1">0/120</span>
                                                                                    </div>
                                                                                </div>
                                                                                <input type="hidden" name="lang[]" value="{{$lang}}">
                                            @endforeach
                                        @else
                                            <div class="col-12">
                                                <div class="mb-2">
                                                    <label for="header_title"
                                                        class="tps-field__label">{{translate('Title')}}</label>
                                                    <input id="header_title" maxlength="50" type="text"
                                                        name="header_title[]" value="{{ $header_title?->getRawOriginal('value') ?? '' }}" class="form-control"
                                                        placeholder="{{translate('Enter title')}}">
                                                    <span
                                                        class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                                </div>
                                                <div class="mb-4">
                                                    <label for="header_sub_title"
                                                        class="tps-field__label">{{translate('Sub Title')}}</label>
                                                    <input id="header_sub_title" maxlength="120" type="text"
                                                        name="header_sub_title[]" value="{{ $header_sub_title?->getRawOriginal('value') ?? '' }}" class="form-control"
                                                        placeholder="{{translate('Enter subtitle')}}">
                                                    <span
                                                        class="text-right text-counting color-A7A7A7 d-block mt-1">0/120</span>
                                                </div>
                                                <div class="mb-0">
                                                    <label for="header_tag_line"
                                                        class="tps-field__label">{{translate('Tag Line')}}</label>
                                                    <input id="header_tag_line" type="text" name="header_tag_line[]" maxlength="120"
                                                        value="{{ $header_tag_line?->getRawOriginal('value') ?? '' }}"
                                                        class="form-control"
                                                        placeholder="{{translate('messages.Tag Line')}}">
                                                    <span
                                                        class="text-right text-counting color-A7A7A7 d-block mt-1">0/120</span>
                                                </div>
                                            </div>
                                            <input type="hidden" name="lang[]" value="default">
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="tps-card mb-3">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-poi-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Pick Location Section') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The prompt shown above the location search bar.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div>
                            @php($pick_location_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'pick_location_title')->first())
                            @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
                            @if($language)
                                <ul class="nav nav-tabs mb-3 border-0">
                                    <li class="nav-item">
                                        <a class="nav-link lang_link active" href="#"
                                            id="default-link-location">{{translate('Default')}}</a>
                                    </li>
                                    @foreach (json_decode($language) as $lang)
                                        <li class="nav-item">
                                            <a class="nav-link lang_link" href="#"
                                                id="{{ $lang }}-link-location">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="row">
                                <div class="col-lg-12">
                                    @if ($language)
                                        <div class="lang_form default-form">
                                            <div class="mb-0">
                                                <label for="pick_location_title"
                                                    class="tps-field__label">{{translate('Title')}}({{ translate('Default') }})<span
                                                        class="form-label-secondary" data-toggle="tooltip"
                                                        data-placement="right"
                                                        data-original-title="{{ translate('This text appears as the label or heading above the location search bar.') }} {{ translate('Character limit') }}: 50">
                                                        <i class="tio-info color-A7A7A7"></i>
                                                    </span> <span class="tps-req">*</span>
                                                </label>
                                                <input id="pick_location_title" type="text" maxlength="50"
                                                    name="pick_location_title[]"
                                                    value="{{ $pick_location_title?->getRawOriginal('value') ?? '' }}"
                                                    class="form-control"
                                                    placeholder="{{translate('Enter title')}}">
                                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                            </div>
                                        </div>
                                        @foreach(json_decode($language) as $lang)
                                                                        <?php
                                            if (isset($pick_location_title->translations) && count($pick_location_title->translations)) {
                                                $pick_location_title_translate = [];
                                                foreach ($pick_location_title->translations as $t) {
                                                    if ($t->locale == $lang && $t->key == 'pick_location_title') {
                                                        $pick_location_title_translate[$lang]['value'] = $t->value;
                                                    }
                                                }
                                            }
                                                                                            ?>
                                                                        <div class="d-none lang_form" id="{{$lang}}-form-location">
                                                                            <div class="mb-0">
                                                                                <label for="pick_location_title{{$lang}}"
                                                                                    class="tps-field__label">{{translate('Title')}}({{strtoupper($lang)}})<span
                                                                                        class="form-label-secondary" data-toggle="tooltip"
                                                                                        data-placement="right"
                                                                                        data-original-title="{{ translate('This text appears as the label or heading above the location search bar.') }} {{ translate('Character limit') }}: 50">
                                                                                        <i class="tio-info color-A7A7A7"></i>
                                                                                    </span></label>
                                                                                <input id="pick_location_title{{$lang}}" type="text" maxlength="50"
                                                                                    name="pick_location_title[]"
                                                                                    value="{{ $pick_location_title_translate[$lang]['value'] ?? '' }}"
                                                                                    class="form-control"
                                                                                    placeholder="{{translate('Enter title')}}">
                                                                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                                                            </div>
                                                                        </div>
                                        @endforeach
                                    @else
                                        <div class="mb-0">
                                            <label for="pick_location_title"
                                                class="tps-field__label">{{translate('Title')}}</label>
                                            <input id="pick_location_title" maxlength="50" type="text"
                                                name="pick_location_title[]" value="{{ $pick_location_title?->getRawOriginal('value') ?? '' }}" class="form-control"
                                                placeholder="{{translate('Enter title')}}">
                                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                        </div>
                                        <input type="hidden" name="lang[]" value="default">
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="tps-actions--sticky">
                    <div class="tps-card">
                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                        </div>
                    </div>
                </div>
            </form>
            <form id="header_icon_form" action="{{ route('admin.remove_image') }}" method="post">
                @csrf
                <input type="hidden" name="id" value="{{  $header_icon?->id}}">
                <input type="hidden" name="model_name" value="DataSetting">
                <input type="hidden" name="image_path" value="header_icon">
                <input type="hidden" name="field_name" value="value">
            </form>
</div>


<div id="hero_section" class="custom-offcanvas offcanvas-750 d-flex flex-column justify-content-between">
    <form action="{{ route('taxvat.store') }}" method="post">
        <div>
            <div
                class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                <div class="py-1">
                    <h3 class="mb-0 line--limit-1">{{ translate('messages.Hero Section Preview') }}</h3>
                </div>
                <button type="button"
                    class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                    aria-label="Close">
                    &times;
                </button>
            </div>
            <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                <section class="common-section-view bg-white border rounded-10 my-xl-3 mx-xl-3">
                    <div class="common-section-inner cus-gradient rounded-10">
                        <div class="py-sm-5 py-3 px-sm-4 px-2 text-center">
                            <h2 class="mb-lg-3 mb-2 fs-24">
                                {!! \App\CentralLogics\Helpers::highlightWords(text:$header_title?->value ?? 'Your Everyday $Needs$, Delivered $Fast$') !!}
                            </h2>
                            <p class="text-title fs-14 mb-xl-4 mb-lg-4 mb-3">
                                {{ $header_sub_title?->value ?? 'Enter your address to enjoy fast delivery of groceries, food, medicine, parcels & more from your favorite local stores with 6amMart.' }}
                            </p>
                            <p class="fs-20 text-dark mb-20">
                                {{$header_tag_line?->value ?? 'Discover everything you need near you'}}
                            </p>
                            <div class="mx-auto max-w-650 bg-white rounded p-xxl-30 p-sm-2">
                                <div class="input-group bg--secondary border shadow-sm rounded">
                                    <div class="input-group-prepend">
                                        <span class="input-group-text bg--secondary border-0 rounded-pill pl-sm-3 pl-2">
                                            <i class="tio-poi-outlined"></i>
                                        </span>
                                    </div>
                                    <input type="text"
                                        class="form-control border-0 bg--secondary pl-1 focus-0 outline-none shadow-0"
                                        placeholder="{{$pick_location_title?->value ?? 'Search location here....'}}" aria-label="Search location">
                                    <div
                                        class="input-group-append d-flex justify-content-sm-start justify-content-end align-items-center gap-2">
                                        <div class="cursor-pointer"><i class="tio-my-location text-base-clr fs-20"></i>
                                        </div>
                                        <button
                                            class="btn btn--primary px-sm-3 px-2 base-bg-cmn base-border-cmn rounded-pill px-3 fs-14 h-100"
                                            type="button">
                                            <i class="tio-open-in-new"></i> Discover
                                        </button>
                                    </div>
                                </div>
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
