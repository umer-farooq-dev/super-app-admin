@php use App\CentralLogics\Helpers;use App\Models\DataSetting; @endphp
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

        @php($gallery_section_status = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "gallery_section_status")->first())
        <div class="tps-card mb-3">
            <div class="tps-card__head align-items-center">
                <span class="tps-card__brand"><i class="tio-visible-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Show Gallery Section') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('If you turn off the availability status, this section will not show on the website') }}</p>
                </div>
                <div class="tps-card__aside">
                    <button type="button" class="btn btn-outline-primary offcanvas-trigger" data-target="#gallery_section">
                        <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                    </button>
                    <form
                        action="{{ route('admin.business-settings.statusUpdate', ['type' => 'react_landing_page', 'key' => 'gallery_section_status']) }}"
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
                            {{ $gallery_section_status?->value ? 'checked' : '' }}>
                        <span class="toggle-switch-label text">
                            <span class="toggle-switch-indicator"></span>
                        </span>
                    </label>
                </div>
            </div>
        </div>

        @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
        @php($gallery_content_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'gallery_content_title')->first())
        @php($gallery_content_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'gallery_content_sub_title')->first())
        <?php
        $keys = ['gallery_section_status', 'gallery_section_title', 'gallery_section_sub_title',
            'gallery_image_1', 'gallery_image_2', 'gallery_image_3', 'gallery_image_4', 'gallery_image_5', 'gallery_image_6'];
        $reactHeaders = DataSetting::withoutGlobalScope('translate')
            ->with(['translations', 'storage'])
            ->where('type', 'react_landing_page')
            ->whereIn('key', $keys)
            ->get()
            ->keyBy('key');
        $gallery_section_status = $reactHeaders['gallery_section_status'] ?? null;
        $gallery_section_title = $reactHeaders['gallery_section_title'] ?? null;
        $gallery_section_sub_title = $reactHeaders['gallery_section_sub_title'] ?? null;
        $gallery_image_1 = $reactHeaders['gallery_image_1'] ?? null;
        $gallery_image_2 = $reactHeaders['gallery_image_2'] ?? null;
        $gallery_image_3 = $reactHeaders['gallery_image_3'] ?? null;
        $gallery_image_4 = $reactHeaders['gallery_image_4'] ?? null;
        ?>
        <form action="{{ route('admin.business-settings.react-landing-page-settings-update', 'gallery-section') }}"
              method="POST" enctype="multipart/form-data">
            @csrf
            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-text"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('messages.Gallery Content') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('Showcase high-quality food images to attract users visually.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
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
                                <label for="gallery_content_title"
                                       class="tps-field__label">{{translate('Title')}}
                                    ({{ translate('Default') }})
                                    <span class="form-label-secondary" data-toggle="tooltip"
                                          data-placement="right"
                                          data-original-title="{{ translate('Character limit') }}: 50">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span>
                                    <span class="tps-req">*</span>
                                </label>
                                <input id="gallery_content_title" type="text" maxlength="50"
                                       name="gallery_content_title[]"
                                       value="{{ $gallery_content_title?->getRawOriginal('value') ?? '' }}"
                                       class="form-control"
                                       placeholder="{{translate('Enter title')}}">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                            </div>
                            <div class="mb-0">
                                <label for="gallery_content_sub_title"
                                       class="tps-field__label">{{translate('Sub Title')}}
                                    ({{ translate('Default') }})
                                    <span class="form-label-secondary" data-toggle="tooltip"
                                          data-placement="right"
                                          data-original-title="{{ translate('Character limit') }}: 200">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span>
                                    <span class="tps-req">*</span>
                                </label>
                                <input id="gallery_content_sub_title" type="text" maxlength="200"
                                       name="gallery_content_sub_title[]"
                                       value="{{ $gallery_content_sub_title?->getRawOriginal('value') ?? '' }}"
                                       class="form-control"
                                       placeholder="{{translate('Enter subtitle')}}">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="default">

                        @foreach(json_decode($language) as $lang)
                            <?php
                            $gallery_content_title_translate = [];
                            $gallery_content_sub_title_translate = [];

                            if (isset($gallery_content_title->translations) && count($gallery_content_title->translations)) {
                                foreach ($gallery_content_title->translations as $t) {
                                    if ($t->locale == $lang && $t->key == 'gallery_content_title') {
                                        $gallery_content_title_translate[$lang]['value'] = $t->value;
                                    }
                                }
                            }

                            if (isset($gallery_content_sub_title->translations) && count($gallery_content_sub_title->translations)) {
                                foreach ($gallery_content_sub_title->translations as $t) {
                                    if ($t->locale == $lang && $t->key == 'gallery_content_sub_title') {
                                        $gallery_content_sub_title_translate[$lang]['value'] = $t->value;
                                    }
                                }
                            }
                            ?>
                            <div class="d-none lang_form" id="{{$lang}}-form">
                                <div class="mb-3">
                                    <label for="gallery_content_title{{$lang}}"
                                           class="tps-field__label">{{translate('Title')}}
                                        ({{strtoupper($lang)}})<span class="form-label-secondary"
                                                                     data-toggle="tooltip"
                                                                     data-placement="right"
                                                                     data-original-title="{{ translate('Character limit') }}: 50">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span>
                                    </label>
                                    <input id="gallery_content_title{{$lang}}" type="text" maxlength="50"
                                           name="gallery_content_title[]"
                                           value="{{ $gallery_content_title_translate[$lang]['value'] ?? '' }}"
                                           class="form-control"
                                           placeholder="{{translate('Enter title')}}">
                                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                                </div>
                                <div class="mb-0">
                                    <label for="gallery_content_sub_title{{$lang}}"
                                           class="tps-field__label">{{translate('Sub Title')}}
                                        ({{strtoupper($lang)}})<span class="form-label-secondary"
                                                                     data-toggle="tooltip"
                                                                     data-placement="right"
                                                                     data-original-title="{{ translate('Character limit') }}: 200">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span>
                                    </label>
                                    <input id="gallery_content_sub_title{{$lang}}" type="text"
                                           maxlength="200"
                                           name="gallery_content_sub_title[]"
                                           value="{{ $gallery_content_sub_title_translate[$lang]['value'] ?? '' }}"
                                           class="form-control"
                                           placeholder="{{translate('Enter subtitle')}}">
                                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                                </div>
                            </div>
                            <input type="hidden" name="lang[]" value="{{$lang}}">
                        @endforeach
                    @else
                        <div class="mb-3">
                            <label for="gallery_content_title"
                                   class="tps-field__label">{{translate('Title')}} <span class="tps-req">*</span></label>
                            <input id="gallery_content_title" maxlength="50" type="text"
                                   name="gallery_content_title[]"
                                   value="{{ $gallery_content_title?->getRawOriginal('value') ?? '' }}"
                                   class="form-control"
                                   placeholder="{{translate('Enter title')}}">
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                        </div>
                        <div class="mb-0">
                            <label for="gallery_content_sub_title"
                                   class="tps-field__label">{{translate('Sub Title')}} <span class="tps-req">*</span></label>
                            <input id="gallery_content_sub_title" maxlength="200" type="text"
                                   name="gallery_content_sub_title[]"
                                   value="{{ $gallery_content_sub_title?->getRawOriginal('value') ?? '' }}"
                                   class="form-control"
                                   placeholder="{{translate('Enter subtitle')}}">
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                        </div>
                        <input type="hidden" name="lang[]" value="default">
                    @endif
                </div>
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                </div>
            </div>
        </form>

        @php($galleryImageLabels = [1 => translate('First image'), 2 => translate('Second image'), 3 => translate('Third image'), 4 => translate('Fourth image')])
        <div class="row g-3">
            @for($i = 1; $i <= 4; $i++)
                <?php
                $imageVar = "gallery_image_{$i}";
                $image = $$imageVar ?? null;
                $imageUrl = $image?->value
                    ? Helpers::get_full_url(
                        'gallery_section',
                        $image->value,
                        $image->storage[0]->value ?? 'public',
                        'upload_1_1',
                    )
                    : '';
                ?>
                @php($status = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', "gallery_image_{$i}_status")->first())
                <div class="col-md-6">
                    <form class="custom-validation"
                          action="{{ route('admin.business-settings.react-landing-page-settings-update', 'gallery-section-images') }}"
                          method="POST" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" value="{{$i}}" name="gallery_tab">
                        <div class="tps-card">
                            <div class="tps-card__head align-items-center">
                                <span class="tps-card__brand"><i class="tio-photo-gallery-outlined"></i></span>
                                <div class="tps-card__titles">
                                    <h2 class="tps-card__title">{{ $galleryImageLabels[$i] }}</h2>
                                    <p class="tps-card__subtitle">{{ translate('A square image shown in the gallery grid.') }}</p>
                                </div>
                                <div class="tps-card__aside">
                                    <label
                                        class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between align-items-center gap-3 border rounded px-3 m-0">
                                        <span class="w-auto switch--label text-nowrap text-title">{{ translate('messages.Status') }}</span>
                                        <input type="checkbox" class="status toggle-switch-input" value="1"
                                               name="gallery_image_{{$i}}_status"
                                            {{$status?->value ? 'checked' : ''}}>
                                        <span class="toggle-switch-label text">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="tps-card__body">
                                <div class="text-center">
                                    <span class="tps-field__label justify-content-center">{{ translate('Upload image') }}</span>
                                    <div class="mx-auto text-center error-wrapper">
                                        <div class="upload-file_custom">
                                            <input type="file" id="gallery_image_input_{{ $i }}"
                                                   name="gallery_image_{{ $i }}"
                                                   class="upload-file__input single_file_input"
                                                   accept=".webp, .jpg, .jpeg, .png, .gif" {{$image?->value ? '': 'required'}}>
                                            <label class="upload-file__wrapper ratio-1 m-0">
                                                <div class="upload-file-textbox text-center">
                                                    <img width="22" class="svg"
                                                         src="{{asset('public/assets/admin/img/document-upload.svg')}}"
                                                         alt="img">
                                                    <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                                        <span class="theme-clr">{{ translate('Click to upload') }}</span>
                                                        <br>
                                                        {{ translate('or drag and drop') }}
                                                    </h6>
                                                </div>
                                                <img class="upload-file-img" loading="lazy"
                                                     src="{{ $imageUrl }}"
                                                     data-default-src="{{ $imageUrl ??'' }}"
                                                     alt="">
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
                                                    <input type="hidden"
                                                           name="gallery_image_{{$i}}_remove"
                                                           id="gallery_image_{{$i}}"
                                                           value="1"
                                                           disabled>
                                                    <button type="button"
                                                            class="remove_btn btn icon-btn"
                                                            data-card="{{$i}}">
                                                        <i class="tio-delete text-danger"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <span class="tps-field__hint d-block mt-3">{{ 'JPG, JPEG, PNG, GIF' . ' image, max ' . 2 . ' MB'}} <span
                                            class="font-medium text-title">(1:1)</span></span>
                                </div>
                            </div>
                            <div class="tps-card__foot">
                                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
                                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                            </div>
                        </div>
                    </form>
                </div>
            @endfor
        </div>
    </div>


    <div id="gallery_section" class="custom-offcanvas offcanvas-750 d-flex flex-column justify-content-between">
        <form action="{{ route('taxvat.store') }}" method="post">
            <div>
                <div
                    class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                    <div class="py-1">
                        <h3 class="mb-0 line--limit-1">{{ translate('messages.Gallery Section Preview') }}</h3>
                    </div>
                    <button type="button"
                            class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                            aria-label="Close">
                        &times;
                    </button>
                </div>
                <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                    <section class="common-section-view bg-white border rounded-10">
                        <div class="mb-4 text-center">
                            <h2 class="mb-lg-1 mb-1 fs-24">
                                {!! Helpers::highlightWords($gallery_content_title?->value ?? 'See $6amMart$ in Action') !!}
                            </h2>
                            <p class="text-title fs-14 m-0">
                                {{$gallery_content_sub_title?->value ?? 'Explore how customers use our services, vendors grow their business'}}
                            </p>
                        </div>
                        <div class="container p-0">
                            <div class="row g-xl-20 g-1">
                                <div class="col-xl-4 col-lg-6 col-6">
                                    <div class="bg-ECEEF1 w-100 gallery-thumb-h-450 rounded-10">
                                        <img src="{{ $gallery_image_1?->value
                                ? Helpers::get_full_url(
                                    'gallery_section',
                                    $gallery_image_1->value,
                                    $gallery_image_1->storage[0]->value ?? 'public',
                                    'upload_1_1',
                                )
                                :asset('/public/assets/admin/img/400x400/ract-gallery1.jpg') }}"
                                             alt="" class="rounded-10 w-100 h-100">
                                    </div>
                                </div>
                                <div class="col-xl-8 col-lg-6 col-6">
                                    <div class="row g-xl-20 g-1">
                                        <div class="col-xl-6 col-6">
                                            <div class="bg-ECEEF1 w-100 gallery-thumb-h-220 rounded-10">
                                                <img
                                                    src="{{ $gallery_image_2?->value
                                ? Helpers::get_full_url(
                                    'gallery_section',
                                    $gallery_image_2->value,
                                    $gallery_image_2->storage[0]->value ?? 'public',
                                    'upload_1_1',
                                )
                                :asset('/public/assets/admin/img/400x400/ract-gallery2.jpg') }}"
                                                    alt="" class="rounded-10 w-100 h-100">
                                            </div>
                                        </div>
                                        <div class="col-xl-6 col-6">
                                            <div class="bg-ECEEF1 w-100 gallery-thumb-h-220 rounded-10">
                                                <img
                                                    src="{{ $gallery_image_3?->value
                                ? Helpers::get_full_url(
                                    'gallery_section',
                                    $gallery_image_3->value,
                                    $gallery_image_3->storage[0]->value ?? 'public',
                                    'upload_1_1',
                                )
                                :asset('/public/assets/admin/img/400x400/ract-gallery3.jpg') }}"
                                                    alt="" class="rounded-10 w-100 h-100">
                                            </div>
                                        </div>
                                        <div class="col-xl-12">
                                            <div class="bg-ECEEF1 w-100 gallery-thumb-h-220 rounded-10">
                                                <img
                                                    src="{{ $gallery_image_4?->value
                                ? Helpers::get_full_url(
                                    'gallery_section',
                                    $gallery_image_4->value,
                                    $gallery_image_4->storage[0]->value ?? 'public',
                                    'upload_1_1',
                                )
                                :asset('/public/assets/admin/img/400x400/ract-gallery4.jpg') }}"
                                                    alt="" class="rounded-10 w-100 h-100">
                                            </div>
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

@push('script_2')
    <script>
        $(function () {
            document.querySelectorAll('.remove_btn').forEach(function (button) {
                button.addEventListener('click', function () {
                    const cardNumber = this.dataset.card;
                    const fileInput = document.getElementById('gallery_image_input_' + cardNumber);
                    const removeFlag = document.getElementById('gallery_image_' + cardNumber);

                    if (removeFlag) {
                        removeFlag.removeAttribute('disabled');
                        removeFlag.value = '1';
                    }

                    if (fileInput) {
                        fileInput.removeAttribute('disabled');
                        fileInput.setAttribute('required', 'required');
                        fileInput.value = '';

                        const wrapper = fileInput.closest('.upload-file_custom');
                        if (wrapper) {
                            const textbox = wrapper.querySelector('.upload-file-textbox');
                            if (textbox) textbox.style.display = 'block';
                            const img = wrapper.querySelector('.upload-file-img');
                            if (img) img.style.display = 'none';
                        }
                    }
                });
            });

            document.querySelectorAll('.single_file_input').forEach(function (input) {
                input.addEventListener('change', function () {
                    const index = this.id.split('gallery_image_input_')[1];
                    const removeFlag = document.getElementById('gallery_image_' + index);
                    if (removeFlag) removeFlag.value = '0';
                    this.removeAttribute('required');
                });
            });
        });
    </script>
@endpush
