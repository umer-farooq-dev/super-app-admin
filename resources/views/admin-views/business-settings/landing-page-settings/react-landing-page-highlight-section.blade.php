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

        @php($highlight_section_status = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "highlight_section_status")->first())
        <div class="tps-card mb-3">
            <div class="tps-card__head align-items-center">
                <span class="tps-card__brand"><i class="tio-visible-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Show Highlight Section') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('If you turn off the availability status, this section will not show on the website') }}</p>
                </div>
                <div class="tps-card__aside">
                    <button type="button" class="btn btn-outline-primary offcanvas-trigger" data-target="#high-light_section">
                        <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                    </button>
                    <form
                        action="{{ route('admin.business-settings.statusUpdate', ['type' => 'react_landing_page', 'key' => 'highlight_section_status']) }}"
                        method="get" id="CheckboxStatus_form">
                    </form>
                    <label class="toggle-switch toggle-switch-sm m-0" for="CheckboxStatus">
                        <input type="checkbox" data-id="CheckboxStatus" data-type="status"
                               data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                               data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                               data-title-on="{{ translate('Do you want to turn on this section?') }}"
                               data-title-off="{{ translate('Do you want to turn off this section?') }}"
                               data-text-on="<p>{{ translate('If you turn this on, the section will be shown on the React landing page.') }}</p>"
                               data-text-off="<p>{{ translate('If you turn this off, the section will not be shown on the React landing page.') }}</p>"
                               class="toggle-switch-input  status dynamic-checkbox" id="CheckboxStatus"
                            {{ $highlight_section_status?->value ? 'checked' : '' }}>
                        <span class="toggle-switch-label text">
                            <span class="toggle-switch-indicator"></span>
                        </span>
                    </label>
                </div>
            </div>
        </div>

        @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
        @php($highlight_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'highlight_title')->first())
        @php($highlight_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'highlight_sub_title')->first())
        @php($highlight_image = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'highlight_image')->first())
        <form class="custom-validation"
              action="{{ route('admin.business-settings.react-landing-page-settings-update', 'highlight-section') }}"
              method="POST" enctype="multipart/form-data">
            @csrf
            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-flash"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Highlight Content Section') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('Showcase the key features or achievements of your platform to build trust and engagement.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div class="row g-4">
                        <div class="col-lg-8">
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
                            @if ($language)
                                <div class="lang_form default-form">
                                    <div class="mb-3">
                                        <label for="highlight_title"
                                               class="tps-field__label">{{translate('Title')}}
                                            ({{ translate('Default') }})
                                            <span class="form-label-secondary" data-toggle="tooltip"
                                                  data-placement="right"
                                                  data-original-title="{{ translate('Character limit') }}: 50">
                                                <i class="tio-info color-A7A7A7"></i>
                                            </span>
                                            <span class="tps-req">*</span>
                                        </label>
                                        <input id="highlight_title" type="text" maxlength="50"
                                               name="highlight_title[]"
                                               value="{{ $highlight_title?->getRawOriginal('value') ?? '' }}"
                                               class="form-control"
                                               placeholder="{{translate('Enter title')}}">
                                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                    </div>
                                    <div class="mb-0">
                                        <label for="highlight_sub_title"
                                               class="tps-field__label">{{translate('Sub Title')}}
                                            ({{ translate('Default') }})
                                            <span class="form-label-secondary" data-toggle="tooltip"
                                                  data-placement="right"
                                                  data-original-title="{{ translate('Character limit') }}: 200">
                                                <i class="tio-info color-A7A7A7"></i>
                                            </span>
                                            <span class="tps-req">*</span>
                                        </label>
                                        <textarea id="highlight_sub_title" rows="2"
                                                  maxlength="200"
                                                  name="highlight_sub_title[]" class="form-control"
                                                  placeholder="{{translate('Enter subtitle')}}">{{ $highlight_sub_title?->getRawOriginal('value') ?? '' }}</textarea>
                                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                                    </div>
                                </div>
                                <input type="hidden" name="lang[]" value="default">
                                @foreach(json_decode($language) as $lang)
                                                <?php
                                                $highlight_title_translate = [];
                                                $highlight_sub_title_translate = [];

                                                if (isset($highlight_title->translations) && count($highlight_title->translations)) {
                                                    foreach ($highlight_title->translations as $t) {
                                                        if ($t->locale == $lang && $t->key == 'highlight_title') {
                                                            $highlight_title_translate[$lang]['value'] = $t->value;
                                                        }
                                                    }
                                                }

                                                if (isset($highlight_sub_title->translations) && count($highlight_sub_title->translations)) {
                                                    foreach ($highlight_sub_title->translations as $t) {
                                                        if ($t->locale == $lang && $t->key == 'highlight_sub_title') {
                                                            $highlight_sub_title_translate[$lang]['value'] = $t->value;
                                                        }
                                                    }
                                                }

                                                ?>
                                    <div class="d-none lang_form" id="{{$lang}}-form">
                                        <div class="mb-3">
                                            <label for="highlight_title{{$lang}}"
                                                   class="tps-field__label">{{translate('Title')}}
                                                ({{strtoupper($lang)}})<span class="form-label-secondary"
                                                                             data-toggle="tooltip"
                                                                             data-placement="right"
                                                                             data-original-title="{{ translate('Character limit') }}: 50">
                                                    <i class="tio-info color-A7A7A7"></i>
                                                </span>
                                            </label>
                                            <input id="highlight_title{{$lang}}" type="text" maxlength="50"
                                                   name="highlight_title[]"
                                                   value="{{ $highlight_title_translate[$lang]['value'] ?? '' }}"
                                                   class="form-control"
                                                   placeholder="{{translate('Enter title')}}">
                                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                        </div>
                                        <div class="mb-0">
                                            <label for="highlight_sub_title{{$lang}}"
                                                   class="tps-field__label">{{translate('Sub Title')}}
                                                ({{strtoupper($lang)}})<span class="form-label-secondary"
                                                                             data-toggle="tooltip"
                                                                             data-placement="right"
                                                                             data-original-title="{{ translate('Character limit') }}: 200">
                                                    <i class="tio-info color-A7A7A7"></i>
                                                </span>
                                            </label>
                                            <textarea id="highlight_sub_title{{$lang}}" rows="2"
                                                      maxlength="200" name="highlight_sub_title[]"
                                                      class="form-control"
                                                      placeholder="{{translate('Enter subtitle')}}">{{ $highlight_sub_title_translate[$lang]['value'] ?? '' }}</textarea>
                                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                                        </div>
                                    </div>
                                    <input type="hidden" name="lang[]" value="{{$lang}}">
                                @endforeach
                            @else
                                <div class="mb-3">
                                    <label for="highlight_title"
                                           class="tps-field__label">{{translate('Title')}} <span class="tps-req">*</span></label>
                                    <input id="highlight_title" maxlength="50" type="text"
                                           name="highlight_title[]"
                                           value="{{ $highlight_title?->getRawOriginal('value') ?? '' }}"
                                           class="form-control"
                                           placeholder="{{translate('Enter title')}}">
                                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                </div>
                                <div class="mb-0">
                                    <label for="highlight_sub_title"
                                           class="tps-field__label">{{translate('Sub Title')}} <span class="tps-req">*</span></label>
                                    <textarea id="highlight_sub_title" rows="2" maxlength="200"
                                              name="highlight_sub_title[]" class="form-control"
                                              placeholder="{{translate('Enter subtitle')}}">{{ $highlight_sub_title?->getRawOriginal('value') ?? '' }}</textarea>
                                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                                </div>
                                <input type="hidden" name="lang[]" value="default">
                            @endif
                        </div>
                        <div class="col-lg-4">
                            <div class="text-center">
                                <span class="tps-field__label justify-content-center">{{ translate('Upload Highlight Section Image') }}</span>
                                <div class="mx-auto text-center error-wrapper">
                                    <div class="upload-file_custom ratio-1 h-100px">
                                        <input type="file" name="highlight_image"
                                               class="upload-file__input single_file_input"
                                               accept=".webp, .jpg, .jpeg, .png, .gif" {{ $highlight_image?->value ? '' : 'required' }}>
                                        <label class="upload-file__wrapper w-100 h-100 m-0">
                                            <div class="upload-file-textbox text-center"
                                                 style="{{ $highlight_image?->value ? 'display: none;' : '' }}">
                                                <img width="22" class="svg"
                                                     src="{{asset('public/assets/admin/img/document-upload.svg')}}"
                                                     alt="img">
                                                <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                                    <span class="theme-clr">{{ translate('Click to upload') }}</span>
                                                    <br>
                                                    {{ translate('or drag and drop') }}
                                                </h6>
                                            </div>
                                                <img class="upload-file-img " loading="lazy" src="{{ $highlight_image?->value
    ? \App\CentralLogics\Helpers::get_full_url('highlight_section', $highlight_image->value, $highlight_image->storage[0]?->value ?? 'public', 'aspect_1')
    : '' }}" data-default-src="{{ $highlight_image?->value
    ? \App\CentralLogics\Helpers::get_full_url('highlight_section', $highlight_image->value, $highlight_image->storage[0]?->value ?? 'public', 'aspect_1')
    : '' }}" alt="">
                                        </label>
                                        <div class="overlay">
                                            <div
                                                class="d-flex gap-1 justify-content-center align-items-center h-100">
                                                <button type="button"
                                                        class="btn btn-outline-info icon-btn view_btn">
                                                    <i class="tio-invisible"></i>
                                                </button>
                                                <button type="button"
                                                        class="btn btn-outline-info icon-btn edit_btn">
                                                    <i class="tio-edit"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <span class="tps-field__hint d-block mt-3">{{ 'JPG, JPEG, PNG, GIF' . ' image, max ' . 2 . ' MB'}} <span
                                        class="font-medium text-title">(1:1)</span></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                </div>
            </div>
        </form>
    </div>


    <div id="high-light_section" class="custom-offcanvas offcanvas-750 d-flex flex-column justify-content-between">
        <form action="{{ route('taxvat.store') }}" method="post">
            <div>
                <div
                    class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                    <div class="py-1">
                        <h3 class="mb-0 line--limit-1">{{ translate('messages.Highlight Section Preview') }}</h3>
                    </div>
                    <button type="button"
                            class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                            aria-label="Close">
                        &times;
                    </button>
                </div>
                <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                    <section class="common-section-view bg-white border rounded-10 my-xl-3 mx-xl-3">
                        <div
                            class="common-section-inner highlight-gradient rounded-20 py-sm-4 py-3 px-xxl-5 px-xl-3 px-sm-3 px-3">
                            <div
                                class="d-flex align-items-center gap-3 flex-wrap justify-content-xl-between justify-content-center text-xl-start text-center flex-xl-nowrap">
                                <div class="d-flex gap-xxl-20 align-items-center flex-xl-nowrap flex-wrap">
                                    <div class="w-100px min-w-100px h-100px d-center mb-xl-0 mb-2 mx-auto">
                                        <img src="{{ $highlight_image?->value
    ? \App\CentralLogics\Helpers::get_full_url('highlight_section', $highlight_image->value, $highlight_image->storage[0]?->value ?? 'public', 'aspect_1')
    :asset('/public/assets/admin/img/400x400/high-light-car.png') }}" alt=""
                                             class="object-contain">
                                    </div>
                                    <div>
                                        <h2 class="mb-lg-2 mb-1 fs-20 text-white">
                                            {{$highlight_title?->value ?? 'Ride Anytime, Anywhere'}}
                                        </h2>
                                        <p class="fs-12 m-0 text-white">
                                            {{$highlight_sub_title?->value ?? '6amMart makes it easy to rent vehicles quickly and affordably.'}}
                                        </p>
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
