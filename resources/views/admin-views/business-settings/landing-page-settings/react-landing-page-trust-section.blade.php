@extends('layouts.admin.app')

@section('title', translate('React landing page'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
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

    @php($trust_section_status = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "trust_section_status")->first())
    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-verified"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Trust section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('If you turn off the availability status, this section will not show on the website') }}</p>
            </div>
            <div class="tps-card__aside">
                <form
                    action="{{ route('admin.business-settings.statusUpdate', ['type' => 'react_landing_page', 'key' => 'trust_section_status']) }}"
                    method="get" id="CheckboxStatus_form">
                </form>
                <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between align-items-center gap-3 border rounded px-3 m-0" for="CheckboxStatus">
                    <span class="text-title text-nowrap">{{ translate('Status') }}</span>
                    <input type="checkbox" data-id="CheckboxStatus" data-type="status"
                           data-image-on="{{ asset('/public/assets/admin/img/status-ons.png') }}"
                           data-image-off="{{ asset('/public/assets/admin/img/off-danger.png') }}"
                           data-title-on="{{ translate('Do you want to turn on this section?') }}"
                           data-title-off="{{ translate('Do you want to turn off this section?') }}"
                           data-text-on="<p>{{ translate('If you turn this on, the section will be shown on the React landing page.') }}"
                           data-text-off="<p>{{ translate('If you turn this off, the section will not be shown on the React landing page.') }}</p>"
                           class="toggle-switch-input  status dynamic-checkbox" id="CheckboxStatus"
                        {{ $trust_section_status?->value ? 'checked' : '' }}>
                    <span class="toggle-switch-label text">
                        <span class="toggle-switch-indicator"></span>
                    </span>
                </label>
                <button type="button" class="btn btn-outline-primary offcanvas-trigger"
                        data-target="#trust_section">
                    <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                </button>
            </div>
        </div>
    </div>

    @php($numCards = 4)
    @php($cardLabels = [1 => translate('First card'), 2 => translate('Second card'), 3 => translate('Third card'), 4 => translate('Fourth card')])
    @php($language = App\CentralLogics\Helpers::get_business_settings('language'))

    <div class="row g-3">
        @for ($i = 1; $i <= $numCards; $i++)
            <div class="col-md-6">
                <form class="custom-validation"
                      action="{{ route('admin.business-settings.react-landing-page-settings-update', 'trust-section-card-' . $i) }}"
                      method="POST" enctype="multipart/form-data">
                    @csrf
                    @php($trust_status = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "trust_status_card_$i")->first())
                    @php($trust_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', "trust_title_card_$i")->first())
                    @php($trust_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', "trust_sub_title_card_$i")->first())
                    @php($trust_image = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "trust_image_card_$i")->first())

                    <div class="tps-card">
                        <div class="tps-card__head align-items-center">
                            <span class="tps-card__brand"><i class="tio-award-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ $cardLabels[$i] }}</h2>
                                <p class="tps-card__subtitle">{{ translate('The image, figure and caption shown on this card.') }}</p>
                            </div>
                            <div class="tps-card__aside">
                                <label
                                    class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between align-items-center gap-3 border rounded px-3 m-0">
                                    <span
                                        class="w-auto switch--label text-nowrap text-title">{{ translate('messages.Status') }}</span>
                                    <input type="checkbox" class="status toggle-switch-input"
                                           name="trust_status_card_{{ $i }}"
                                           value="1" {{ $trust_status?->value ? 'checked' : '' }}>
                                    <span class="toggle-switch-label text">
                                        <span class="toggle-switch-indicator"></span>
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="tps-group">
                                <div class="tps-field text-center mb-0">
                                    <label class="tps-field__label justify-content-center">{{ translate('Image') }}</label>
                                    <div class="mx-auto text-center error-wrapper">
                                        <div class="upload-file_custom ratio-1 h-100px">
                                            @if($trust_image?->value)
                                                <input type="hidden" name="trust_image_card_{{ $i }}_existing"
                                                       value="{{ $trust_image->value }}">
                                            @endif
                                            <input type="file" id="trust_image_input_{{ $i }}" name="trust_image_card_{{ $i }}"
                                                   class="upload-file__input single_file_input"
                                                   accept=".webp, .jpg, .jpeg, .png, .gif" {{ $trust_image?->value ? '' : 'required' }}>
                                            <label class="upload-file__wrapper w-100 h-100 m-0">
                                                <div class="upload-file-textbox text-center"
                                                     style="{{ $trust_image?->value ? 'display: none;' : '' }}">
                                                    <img width="22" class="svg"
                                                         src="{{asset('public/assets/admin/img/document-upload.svg')}}"
                                                         alt="img">
                                                    <h6 class="mt-1 color-656566 fw-medium fs-10 lh-base text-center">
                                                        <span class="theme-clr">Click to upload</span>
                                                        <br>
                                                        Or drag and drop
                                                    </h6>
                                                </div>
                                                <img class="upload-file-img" loading="lazy" src="{{ $trust_image?->value
    ? \App\CentralLogics\Helpers::get_full_url('trust_section', $trust_image->value, $trust_image->storage[0]?->value ?? 'public', 'aspect_1')
    : '' }}" data-default-src="{{ $trust_image?->value
    ? \App\CentralLogics\Helpers::get_full_url('trust_section', $trust_image->value, $trust_image->storage[0]?->value ?? 'public', 'aspect_1')
    : '' }}" alt=""
                                                >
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
                            <div class="tps-group">
                                @if ($language)
                                    <ul class="nav nav-tabs mb-3 border-0">
                                        <li class="nav-item">
                                            <a class="nav-link lang_link active" href="#"
                                               id="default-link-card{{ $i }}">{{translate('Default')}}</a>
                                        </li>
                                        @foreach ($language as $lang)
                                            <li class="nav-item">
                                                <a class="nav-link lang_link" href="#"
                                                   id="{{ $lang }}-link-card{{ $i }}">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                            </li>
                                        @endforeach
                                    </ul>

                                    <div class="lang_form default-form">
                                        <div class="row g-3">
                                            <div class="col-sm-12">
                                                <label for="trust_title_card_{{ $i }}" class="tps-field__label">{{translate('Title')}}
                                                    ({{ translate('Default') }})
                                                    <span class="form-label-secondary" data-toggle="tooltip"
                                                          data-placement="right"
                                                          data-original-title="{{ translate('Character limit') }}: 20">
                                                        <i class="tio-info color-A7A7A7"></i>
                                                    </span>
                                                    <span class="tps-req">*</span>
                                                </label>
                                                <input id="trust_title_card_{{ $i }}" type="text" maxlength="20"
                                                       name="trust_title_card_{{ $i }}[]" class="form-control"
                                                       value="{{ $trust_title?->getRawOriginal('value') ?? '' }}"
                                                       placeholder="{{translate('Enter title')}}"
                                                       required>
                                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/20</span>
                                            </div>
                                            <div class="col-sm-12">
                                                <label for="trust_sub_title_card_{{ $i }}"
                                                       class="tps-field__label">{{translate('Subtitle')}}
                                                    ({{ translate('Default') }})
                                                    <span class="form-label-secondary" data-toggle="tooltip"
                                                          data-placement="right"
                                                          data-original-title="{{ translate('Character limit') }}: 30">
                                                        <i class="tio-info color-A7A7A7"></i>
                                                    </span>
                                                    <span class="tps-req">*</span>
                                                </label>
                                                <input id="trust_sub_title_card_{{ $i }}" type="text" maxlength="30"
                                                       name="trust_sub_title_card_{{ $i }}[]" class="form-control"
                                                       value="{{ $trust_sub_title?->getRawOriginal('value') ?? '' }}"
                                                       placeholder="{{translate('Enter subtitle')}}"
                                                       required>
                                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/30</span>
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">

                                    @foreach($language as $lang)
                                            <?php
                                            $trust_title_translate = [];
                                            $trust_sub_title_translate = [];

                                            if (isset($trust_title->translations) && count($trust_title->translations)) {
                                                foreach ($trust_title->translations as $t) {
                                                    if ($t->locale == $lang && $t->key == "trust_title_card_$i") {
                                                        $trust_title_translate[$lang]['value'] = $t->value;
                                                    }
                                                }
                                            }

                                            if (isset($trust_sub_title->translations) && count($trust_sub_title->translations)) {
                                                foreach ($trust_sub_title->translations as $t) {
                                                    if ($t->locale == $lang && $t->key == "trust_sub_title_card_$i") {
                                                        $trust_sub_title_translate[$lang]['value'] = $t->value;
                                                    }
                                                }
                                            }
                                            ?>
                                        <div class="d-none lang_form" id="{{$lang}}-form-card{{ $i }}">
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <label for="trust_title_card_{{ $i }}_{{$lang}}"
                                                           class="tps-field__label">{{translate('Title')}}
                                                        ({{strtoupper($lang)}})
                                                        <span class="form-label-secondary" data-toggle="tooltip"
                                                              data-placement="right"
                                                              data-original-title="{{ translate('Character limit') }}: 20">
                                                            <i class="tio-info color-A7A7A7"></i>
                                                        </span>
                                                    </label>
                                                    <input id="trust_title_card_{{ $i }}_{{$lang}}" type="text"
                                                           maxlength="20"
                                                           name="trust_title_card_{{ $i }}[]"
                                                           value="{{ $trust_title_translate[$lang]['value'] ?? '' }}"
                                                           class="form-control"
                                                           placeholder="{{translate('Enter title')}}">
                                                    <span
                                                        class="text-right text-counting color-A7A7A7 d-block mt-1">0/20</span>
                                                </div>
                                                <div class="col-12">
                                                    <label for="trust_sub_title_card_{{ $i }}_{{$lang}}"
                                                           class="tps-field__label">{{translate('Subtitle')}}
                                                        ({{strtoupper($lang)}})
                                                        <span class="form-label-secondary" data-toggle="tooltip"
                                                              data-placement="right"
                                                              data-original-title="{{ translate('Character limit') }}: 30">
                                                            <i class="tio-info color-A7A7A7"></i>
                                                        </span>
                                                    </label>
                                                    <input id="trust_sub_title_card_{{ $i }}_{{$lang}}" type="text"
                                                           maxlength="30"
                                                           name="trust_sub_title_card_{{ $i }}[]"
                                                           value="{{ $trust_sub_title_translate[$lang]['value'] ?? '' }}"
                                                           class="form-control"
                                                           placeholder="{{translate('Enter subtitle')}}">
                                                    <span
                                                        class="text-right text-counting color-A7A7A7 d-block mt-1">0/30</span>
                                                </div>
                                            </div>
                                        </div>
                                        <input type="hidden" name="lang[]" value="{{$lang}}">
                                    @endforeach
                                @else
                                    <div class="row g-3">
                                        <div class="col-sm-12">
                                            <label for="trust_title_card_{{ $i }}" class="tps-field__label">{{translate('Title')}}
                                                <span class="tps-req">*</span>
                                            </label>
                                            <input id="trust_title_card_{{ $i }}" type="text" maxlength="20"
                                                   name="trust_title_card_{{ $i }}[]" class="form-control"
                                                   value="{{ $trust_title?->getRawOriginal('value') ?? '' }}"
                                                   placeholder="{{translate('Enter title')}}" required>
                                            <span
                                                class="text-right text-counting color-A7A7A7 d-block mt-1">0/20</span>
                                        </div>
                                        <div class="col-sm-12">
                                            <label for="trust_sub_title_card_{{ $i }}"
                                                   class="tps-field__label">{{translate('Subtitle')}}
                                                <span class="tps-req">*</span>
                                            </label>
                                            <input id="trust_sub_title_card_{{ $i }}" type="text" maxlength="30"
                                                   name="trust_sub_title_card_{{ $i }}[]" class="form-control"
                                                   value="{{ $trust_sub_title?->getRawOriginal('value') ?? '' }}"
                                                   placeholder="{{translate('Enter subtitle')}}"
                                                   required>
                                            <span
                                                class="text-right text-counting color-A7A7A7 d-block mt-1">0/30</span>
                                        </div>
                                    </div>
                                    <input type="hidden" name="lang[]" value="default">
                                @endif
                            </div>
                        </div>
                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                        </div>
                    </div>
                </form>
            </div>
        @endfor
    </div>
</div>

    <div id="trust_section" class="custom-offcanvas offcanvas-750 d-flex flex-column justify-content-between">
        <form action="{{ route('taxvat.store') }}" method="post">
            <div>
                <div
                    class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                    <div class="py-1">
                        <h3 class="mb-0 line--limit-1">{{ translate('messages.Trust Section Preview') }}</h3>
                    </div>
                    <button type="button"
                            class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                            aria-label="Close">
                        &times;
                    </button>
                </div>
                <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                    <section class="common-section-view bg-white position-relative border rounded-10">
                        <div class="container p-0">
                            <div class="common-carousel-wrapper">
                                <div class="trust-preview-slide owl-theme owl-carousel">
                                    @for ($i = 1; $i <= $numCards; $i++)
                                        @php($trust_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', "trust_title_card_$i")->first())
                                        @php($trust_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', "trust_sub_title_card_$i")->first())
                                        @php($trust_image = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "trust_image_card_$i")->first())
                                        <div class="items__">
                                            <div class="px-3 py-4 shadow--card d-flex align-items-center gap-3">
                                                <div
                                                    class="thumb-area bg-F5F5F5 rounded-pill w-60px h-60px min-w-60px d-center">
                                                    <img wdith="28" height="28"
                                                         src="{{ $trust_image?->value ? \App\CentralLogics\Helpers::get_full_url('trust_section', $trust_image->value, $trust_image->storage[0]?->value ?? 'public', 'aspect_1') :
                                                            asset('/public/assets/admin/img/order-delivery-list.png') }}"
                                                         alt="" class="min-w-28">
                                                </div>
                                                <div>
                                                    <h2 class="mb-1">{{$trust_title?->value??'10,000+'}}</h2>
                                                    <p class="fs-14 m-0">{{$trust_sub_title?->value ?? 'Orders Delivered'}}</p>
                                                </div>
                                            </div>
                                        </div>
                                    @endfor
                                </div>
                                <div class="custom-owl-nav z-2">
                                    <button type="button" class="custom-prev__ btn border-0 outline-none p-2"><i
                                            class="tio-chevron-left"></i></button>
                                    <button type="button" class="custom-next__ btn border-0 outline-none p-2"><i
                                            class="tio-chevron-right"></i></button>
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
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.remove_btn').forEach(function (button) {
                button.addEventListener('click', function () {
                    const cardNumber = this.dataset.card;
                    const fileInput = document.getElementById('trust_image_input_' + cardNumber);
                    const removeFlag = document.getElementById('trust_image_card_' + cardNumber);

                    if (removeFlag) {
                        removeFlag.removeAttribute('disabled');
                        removeFlag.value = '1';
                    }

                    if (fileInput) {
                        fileInput.removeAttribute('disabled');
                        fileInput.setAttribute('required', 'required');
                        fileInput.value = '';

                        const wrapper = fileInput.closest('.upload-file__wrapper');
                        if (wrapper) {
                            const textbox = wrapper.querySelector('.upload-file-textbox');
                            if (textbox) textbox.style.display = 'block';
                        }

                        const img = wrapper.querySelector('.upload-file-img');
                        if (img) img.style.display = 'none';
                    }
                });
            });

            document.querySelectorAll('.single_file_input').forEach(function (input) {
                input.addEventListener('change', function () {
                    const index = this.id.split('trust_image_input_')[1];
                    const removeFlag = document.getElementById('trust_image_card_' + index);
                    if (removeFlag) removeFlag.value = '0';
                    this.removeAttribute('required');
                });
            });
        });
    </script>

@endpush
