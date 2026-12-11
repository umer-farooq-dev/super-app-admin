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

    @php($banner_section_status = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "banner_section_status")->first())
    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-visible-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Show Banner Section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('If you turn off the availability status, this section will not show on the website') }}</p>
            </div>
            <div class="tps-card__aside">
                <button type="button" class="btn btn-outline-primary offcanvas-trigger" data-target="#banner_section">
                    <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                </button>
                <form
                    action="{{ route('admin.business-settings.statusUpdate', ['type' => 'react_landing_page', 'key' => 'banner_section_status']) }}"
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
                        {{ $banner_section_status?->value ? 'checked' : '' }}>
                    <span class="toggle-switch-label text">
                        <span class="toggle-switch-indicator"></span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    @php($banner = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'banner')->first())
    <form class="custom-validation" action="{{ route('admin.business-settings.react-landing-page-settings-update', 'banner') }}"
          method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-image"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Banner') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Upload an image that represents your brand and makes users want to order immediately.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="text-center">
                    <span class="tps-field__label d-block mb-3">{{ translate('Upload Banner Image') }}</span>
                    <div class="mx-auto text-center error-wrapper">
                        <div class="upload-file_custom ratio-8-1 h-100px">
                            <input type="file" name="banner"
                                   class="upload-file__input single_file_input"
                                   accept="{{IMAGE_EXTENSION}}"
                                   {{ $banner?->value ? '' : 'required' }}>

                            <label class="upload-file__wrapper w-100 h-100 m-0">
                                <div class="upload-file-textbox text-center"
                                     style="{{ $banner?->value ? 'display: none;' : '' }}">
                                    <img width="22" class="svg"
                                         src="{{asset('public/assets/admin/img/document-upload.svg')}}"
                                         alt="upload-placeholder">
                                    <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                        <span class="theme-clr">{{ translate('Click to upload') }}</span><br>{{ translate('or drag and drop') }}
                                    </h6>
                                </div>

                                <img class="upload-file-img"
                                     src="{{ $banner?->value
                                         ? \App\CentralLogics\Helpers::get_full_url('banner_section', $banner->value, $banner->storage[0]?->value ?? 'public', 'aspect_1')
                                         : '' }}"
                                     data-default-src="{{ $banner?->value
                                         ? \App\CentralLogics\Helpers::get_full_url('banner_section', $banner->value, $banner->storage[0]?->value ?? 'public', 'aspect_1')
                                         : '' }}"
                                     style="{{ $banner?->value ? 'display:block;' : 'display:none;' }}">
                            </label>

                            <div class="overlay">
                                <div class="d-flex gap-1 justify-content-center align-items-center h-100">
                                    <button type="button"
                                            class="btn btn-outline-info icon-btn view_btn">
                                        <i class="tio-invisible"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-info icon-btn edit_btn">
                                        <i class="tio-edit"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <p class="fs-10 text-center mb-0 mt-3">
                        {{ 'JPG, JPEG, PNG, GIF' . ' image, max ' . 2 . ' MB' }}
                        <span class="font-medium text-title">(8:1)</span>
                    </p>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
            </div>
        </div>
    </form>
</div>

<div id="banner_section" class="custom-offcanvas offcanvas-750 d-flex flex-column justify-content-between">
    <form action="{{ route('taxvat.store') }}" method="post">
        <div>
            <div
                class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                <div class="py-1">
                    <h3 class="mb-0 line--limit-1">{{ translate('messages.Banner Section Preview') }}</h3>
                </div>
                <button type="button"
                    class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                    aria-label="Close">
                    &times;
                </button>
            </div>
            <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                <section class="common-section-view bg-white border rounded-10">
                    <div class="container p-0">
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="banner-thumb w-100 h-100 rounded-10">
                                    <img  height="80"
                                        src="{{ $banner?->value
                                                 ? \App\CentralLogics\Helpers::get_full_url('banner_section', $banner->value, $banner->storage[0]?->value ?? 'public', 'aspect_1')
                                                 :asset('/public/assets/admin/img/400x400/react-landing-banner.png') }}"
                                        alt="" class="rounded-10 initial--28">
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
