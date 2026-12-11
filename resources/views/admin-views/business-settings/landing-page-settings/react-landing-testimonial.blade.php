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

    @php($testimonial_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'testimonial_title')->first())
    @php($testimonial_sub_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'testimonial_sub_title')->first())
    @php($testimonial_button_title = \App\Models\DataSetting::withoutGlobalScope('translate')->where('type', 'react_landing_page')->where('key', 'testimonial_button_title')->first())
    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
    @php($testimonial_section_status = \App\Models\DataSetting::where('type', 'react_landing_page')->where('key', "testimonial_section_status")->first())
    <div class="tps-card mb-3">
        <div class="tps-card__head align-items-center">
            <span class="tps-card__brand"><i class="tio-visible-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Show Testimonial Section') }}</h2>
                <p class="tps-card__subtitle">{{ translate('If you turn off the availability status, this section will not show on the website') }}</p>
            </div>
            <div class="tps-card__aside">
                <button type="button" class="btn btn-outline-primary offcanvas-trigger" data-target="#testimonialAdd_section">
                    <i class="tio-invisible"></i> {{ translate('Section Preview') }}
                </button>
                <form
                    action="{{ route('admin.business-settings.statusUpdate', ['type' => 'react_landing_page', 'key' => 'testimonial_section_status']) }}"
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
                        {{ $testimonial_section_status?->value ? 'checked' : '' }}>
                    <span class="toggle-switch-label text">
                        <span class="toggle-switch-indicator"></span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    <form action="{{ route('admin.business-settings.react-landing-page-settings-update', 'testimonial-title') }}"
          method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-text"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Testimonial Content') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Manage the main title for the customer reviews section.') }}</p>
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
                    <div class="row g-3 lang_form" id="default-form">
                        <div class="col-sm-12">
                            <label for="testimonial_title" class="tps-field__label">{{translate('Title')}}
                                ({{ translate('Default') }})<span class="form-label-secondary"
                                                                  data-toggle="tooltip"
                                                                  data-placement="right"
                                                                  data-original-title="{{ translate('Character limit') }}: 50">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span></label>
                            <input id="testimonial_title" type="text" maxlength="50"
                                   name="testimonial_title[]"
                                   class="form-control"
                                   value="{{$testimonial_title?->getRawOriginal('value') ?? ''}}"
                                   placeholder="{{translate('Enter title')}}" required>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                        </div>
                        <div class="col-sm-12">
                            <label for="testimonial_sub_title"
                                   class="tps-field__label">{{translate('Subtitle')}}
                                ({{ translate('Default') }})<span class="form-label-secondary"
                                                                  data-toggle="tooltip"
                                                                  data-placement="right"
                                                                  data-original-title="{{ translate('Character limit') }}: 200">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span></label>
                            <input id="testimonial_sub_title" type="text" maxlength="200"
                                   name="testimonial_sub_title[]" class="form-control"
                                   value="{{$testimonial_sub_title?->getRawOriginal('value') ?? ''}}"
                                   placeholder="{{translate('Enter title')}}" required>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                        </div>
                        <div class="col-sm-12">
                            <label for="testimonial_button_title"
                                   class="tps-field__label">{{translate('Button name')}}
                                ({{ translate('Default') }})<span class="form-label-secondary"
                                                                  data-toggle="tooltip"
                                                                  data-placement="right"
                                                                  data-original-title="{{ translate('Character limit') }}: 20">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span></label>
                            <input id="testimonial_button_title" type="text" maxlength="20"
                                   name="testimonial_button_title[]" class="form-control"
                                   value="{{$testimonial_button_title?->getRawOriginal('value') ?? ''}}"
                                   placeholder="{{ translate('Ex') }}: Start selling" required>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/20</span>
                        </div>
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                    @foreach(json_decode($language) as $lang)
                        <?php
                        $testimonial_title_translate = [];
                        $testimonial_sub_title_translate = [];
                        $testimonial_button_title_translate = [];

                        if (isset($testimonial_title->translations) && count($testimonial_title->translations)) {
                            foreach ($testimonial_title->translations as $t) {
                                if ($t->locale == $lang && $t->key == 'testimonial_title') {
                                    $testimonial_title_translate[$lang]['value'] = $t->value;
                                }
                            }
                        }

                        if (isset($testimonial_sub_title->translations) && count($testimonial_sub_title->translations)) {
                            foreach ($testimonial_sub_title->translations as $t) {
                                if ($t->locale == $lang && $t->key == 'testimonial_sub_title') {
                                    $testimonial_sub_title_translate[$lang]['value'] = $t->value;
                                }
                            }
                        }

                        if (isset($testimonial_button_title->translations) && count($testimonial_button_title->translations)) {
                            foreach ($testimonial_button_title->translations as $t) {
                                if ($t->locale == $lang && $t->key == 'testimonial_button_title') {
                                    $testimonial_button_title_translate[$lang]['value'] = $t->value;
                                }
                            }
                        }
                        ?>
                        <div class="row g-3 d-none lang_form" id="{{$lang}}-form">
                            <div class="col-sm-12">
                                <label for="testimonial_title{{$lang}}"
                                       class="tps-field__label">{{translate('Title')}}
                                    ({{strtoupper($lang)}})<span class="form-label-secondary"
                                                                 data-toggle="tooltip"
                                                                 data-placement="right"
                                                                 data-original-title="{{ translate('Character limit') }}: 50">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span></label>
                                <input type="text" id="testimonial_title{{$lang}}" maxlength="50"
                                       name="testimonial_title[]" class="form-control"
                                       value="{{ $testimonial_title_translate[$lang]['value'] ?? '' }}"
                                       placeholder="{{translate('Enter title')}}">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                            </div>
                            <div class="col-sm-12">
                                <label for="testimonial_sub_title{{$lang}}"
                                       class="tps-field__label">{{translate('Subtitle')}}
                                    ({{strtoupper($lang)}})<span
                                        class="form-label-secondary"
                                        data-toggle="tooltip" data-placement="right"
                                        data-original-title="{{ translate('Character limit') }}: 200">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span></label>
                                <input id="testimonial_sub_title{{$lang}}" type="text" maxlength="200"
                                       name="testimonial_sub_title[]" class="form-control"
                                       value="{{ $testimonial_sub_title_translate[$lang]['value'] ?? '' }}"
                                       placeholder="{{translate('Enter title')}}">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                            </div>
                            <div class="col-sm-12">
                                <label for="testimonial_button_title{{$lang}}"
                                       class="tps-field__label">{{translate('Button name')}}
                                    ({{strtoupper($lang)}})<span
                                        class="form-label-secondary"
                                        data-toggle="tooltip" data-placement="right"
                                        data-original-title="{{ translate('Character limit') }}: 20">
                                        <i class="tio-info color-A7A7A7"></i>
                                    </span></label>
                                <input id="testimonial_button_title{{$lang}}" type="text" maxlength="20"
                                       name="testimonial_button_title[]" class="form-control"
                                       value="{{ $testimonial_button_title_translate[$lang]['value'] ?? '' }}"
                                       placeholder="{{ translate('Ex') }}: Start selling">
                                <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/20</span>
                            </div>
                        </div>
                        <input type="hidden" name="lang[]" value="{{$lang}}">
                    @endforeach
                @else
                    <div class="row g-3">
                        <div class="col-sm-12">
                            <label for="testimonial_title"
                                   class="tps-field__label">{{translate('Title')}}<span class="form-label-secondary"
                                                                                       data-toggle="tooltip"
                                                                                       data-placement="right"
                                                                                       data-original-title="{{ translate('Character limit') }}: 50">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span></label>
                            <input id="testimonial_title" type="text" maxlength="50" name="testimonial_title[]"
                                   class="form-control"
                                   value="{{ $testimonial_title?->getRawOriginal('value') ?? '' }}"
                                   placeholder="{{translate('Enter title')}}" required>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/50</span>
                        </div>
                        <div class="col-sm-12">
                            <label for="testimonial_sub_title"
                                   class="tps-field__label">{{translate('Subtitle')}}<span class="form-label-secondary"
                                                                                          data-toggle="tooltip"
                                                                                          data-placement="right"
                                                                                          data-original-title="{{ translate('Character limit') }}: 200">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span></label>
                            <input id="testimonial_sub_title" type="text" maxlength="200"
                                   name="testimonial_sub_title[]" class="form-control"
                                   value="{{$testimonial_sub_title?->getRawOriginal('value') ?? ''}}"
                                   placeholder="{{translate('Enter title')}}" required>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                        </div>
                        <div class="col-sm-12">
                            <label for="testimonial_button_title"
                                   class="tps-field__label">{{translate('Button name')}}<span class="form-label-secondary"
                                                                                            data-toggle="tooltip"
                                                                                            data-placement="right"
                                                                                            data-original-title="{{ translate('Character limit') }}: 20">
                                    <i class="tio-info color-A7A7A7"></i>
                                </span>
                                <span class="tps-req">*</span></label>
                            <input id="testimonial_button_title" type="text" maxlength="20"
                                   name="testimonial_button_title[]" class="form-control"
                                   value="{{$testimonial_button_title?->getRawOriginal('value') ?? ''}}"
                                   placeholder="{{ translate('Ex') }}: Start selling" required>
                            <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/20</span>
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

    <form class="custom-validation"
          action="{{ route('admin.business-settings.react-landing-page-settings-update', 'testimonial-list') }}"
          method="POST" enctype="multipart/form-data">
        @csrf
        <div class="tps-card mb-3">
            <div class="tps-card__head">
                <span class="tps-card__brand"><i class="tio-chat-outlined"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Add Testimonial') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Add and manage individual customer testimonials.') }}</p>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="row g-3">
                    <div class="col-lg-8">
                        @if($language)
                            <ul class="nav nav-tabs mb-3 border-0">
                                <li class="nav-item">
                                    <a class="nav-link lang_link active" href="#"
                                       id="testimonial-default-link">{{translate('Default')}}</a>
                                </li>
                                @foreach (json_decode($language) as $lang)
                                    <li class="nav-item">
                                        <a class="nav-link lang_link" href="#"
                                           id="testimonial-{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                    </li>
                                @endforeach
                            </ul>
                            <div class="row g-3 lang_form" id="testimonial-default-form">
                                <div class="col-md-6">
                                    <label for="name"
                                           class="tps-field__label">{{translate('Reviewer Name')}}
                                        ({{ translate('Default') }})
                                        <span class="form-label-secondary" data-toggle="tooltip"
                                              data-placement="right"
                                              data-original-title="{{ translate('Enter content') }}">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span>
                                        <span class="tps-req">*</span>
                                    </label>
                                    <input id="name" type="text" name="name[]" class="form-control"
                                           placeholder="{{ translate('Ex') }}: John Doe" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="designation"
                                           class="tps-field__label">{{translate('Designation')}}
                                        ({{ translate('Default') }})
                                        <span class="form-label-secondary" data-toggle="tooltip"
                                              data-placement="right"
                                              data-original-title="{{ translate('Enter content') }}">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span>
                                    </label>
                                    <input id="designation" type="text" name="designation[]"
                                           class="form-control"
                                           placeholder="{{translate('Ex') . ':  CTO'}}">
                                </div>
                                <div class="col-md-12">
                                    <label for="review"
                                           class="tps-field__label">{{translate('messages.review')}}
                                        ({{ translate('Default') }})
                                        <span
                                            class="form-label-secondary" data-toggle="tooltip"
                                            data-placement="right"
                                            data-original-title="{{ translate('Character limit') }}: 200">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span>
                                        <span class="tps-req">*</span>
                                    </label>
                                    <textarea id="review" name="review[]" maxlength="200"
                                              placeholder="{{translate('Very Good Company')}}"
                                              class="form-control h92px" required></textarea>
                                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                                </div>
                            </div>
                            <input type="hidden" name="lang[]" value="default">
                            @foreach(json_decode($language) as $lang)
                                <div class="row g-3 d-none lang_form"
                                     id="testimonial-{{$lang}}-form">
                                    <div class="col-md-6">
                                        <label for="name{{$lang}}"
                                               class="tps-field__label">{{translate('Reviewer Name')}}
                                            ({{strtoupper($lang)}})
                                            <span class="form-label-secondary" data-toggle="tooltip"
                                                  data-placement="right"
                                                  data-original-title="{{ translate('Enter content') }}">
                                                <i class="tio-info color-A7A7A7"></i>
                                            </span>
                                        </label>
                                        <input id="name{{$lang}}" type="text" name="name[]"
                                               class="form-control"
                                               placeholder="{{ translate('Ex') }}: John Doe">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="designation{{$lang}}"
                                               class="tps-field__label">{{translate('Designation')}}
                                            ({{strtoupper($lang)}})
                                            <span class="form-label-secondary" data-toggle="tooltip"
                                                  data-placement="right"
                                                  data-original-title="{{ translate('Enter content') }}">
                                                <i class="tio-info color-A7A7A7"></i>
                                            </span>
                                        </label>
                                        <input id="designation{{$lang}}" type="text"
                                               name="designation[]"
                                               class="form-control"
                                               placeholder="{{translate('Ex') . ':  CTO'}}">
                                    </div>
                                    <div class="col-md-12">
                                        <label for="review{{$lang}}"
                                               class="tps-field__label">{{translate('messages.review')}}
                                            ({{strtoupper($lang)}})
                                            <span
                                                class="form-label-secondary" data-toggle="tooltip"
                                                data-placement="right"
                                                data-original-title="{{ translate('Character limit') }}: 200">
                                                <i class="tio-info color-A7A7A7"></i>
                                            </span></label>
                                        <textarea id="review{{$lang}}" name="review[]"
                                                  maxlength="200"
                                                  placeholder="{{translate('Very Good Company')}}"
                                                  class="form-control h92px"></textarea>
                                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                                    </div>
                                </div>
                                <input type="hidden" name="lang[]" value="{{$lang}}">
                            @endforeach
                        @else
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="name"
                                           class="tps-field__label">{{translate('Reviewer Name')}}
                                        <span class="form-label-secondary" data-toggle="tooltip"
                                              data-placement="right"
                                              data-original-title="{{ translate('Enter content') }}">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span>
                                        <span class="tps-req">*</span>
                                    </label>
                                    <input id="name" type="text" name="name[]" class="form-control"
                                           placeholder="{{ translate('Ex') }}: John Doe" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="designation"
                                           class="tps-field__label">{{translate('Designation')}}
                                        <span class="form-label-secondary" data-toggle="tooltip"
                                              data-placement="right"
                                              data-original-title="{{ translate('Enter content') }}">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span>
                                    </label>
                                    <input id="designation" type="text" name="designation[]"
                                           class="form-control"
                                           placeholder="{{translate('Ex') . ':  CTO'}}">
                                </div>
                                <div class="col-md-12">
                                    <label for="review"
                                           class="tps-field__label">{{translate('messages.review')}}<span
                                            class="form-label-secondary" data-toggle="tooltip"
                                            data-placement="right"
                                            data-original-title="{{ translate('Character limit') }}: 200">
                                            <i class="tio-info color-A7A7A7"></i>
                                        </span>
                                        <span class="tps-req">*</span></label>
                                    <textarea id="review" name="review[]" maxlength="200"
                                              placeholder="{{translate('Very Good Company')}}"
                                              class="form-control h92px" required></textarea>
                                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/200</span>
                                </div>
                            </div>
                            <input type="hidden" name="lang[]" value="default">
                        @endif
                    </div>
                    <div class="col-lg-4">
                        <div class="text-center">
                            <span class="tps-field__label d-block mb-3">{{ translate('Reviewer Image') }} <span class="tps-req">*</span></span>
                            <div class="mx-auto text-center error-wrapper">
                                <div class="upload-file_custom ratio-1 h-100px">
                                    <input type="file" name="reviewer_image"
                                           class="upload-file__input single_file_input"
                                           accept=".webp, .jpg, .jpeg, .png, .gif" required>
                                    <label class="upload-file__wrapper w-100 h-100 m-0">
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
                                        <img class="upload-file-img" loading="lazy" src=""
                                             data-default-src="" alt="" style="display: none;">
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
                                            <button type="button" class="remove_btn btn icon-btn">
                                                <i class="tio-delete text-danger"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p class="fs-10 text-center mb-0 mt-3">
                                {{ 'JPG, JPEG, PNG' . ' image, max ' . 2 . ' MB'}} <span
                                    class="font-medium text-title">(1:1)</span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="tps-card__foot">
                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-add-circle"></i> {{ translate('Add') }}</button>
            </div>
        </div>
    </form>

    @php($search = request('search', ''))
    @php($key = explode(' ', $search))
    @php(
            $reviews = App\Models\ReactTestimonial::withStorage()->latest()
            ->when($search, function($query) use($key) {
                $query->where(function($q) use($key) {
                    foreach($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%")
                          ->orWhere('review', 'like', "%{$value}%");
                    }
                });
            })
            ->paginate(config('default_pagination')))
    <div class="card">
        <div class="card-header py-2">
            <div class="search--button-wrapper">
                @include('partials._table-head', [
                    'title'    => translate('messages.Testimonial List'),
                    'count'    => $reviews->total(),
                ])
                <form class="search-form min--270">
                    <div class="input-group input--group">
                        <input type="search" name="search" value="{{request('search')}}" class="form-control"
                               placeholder="{{ translate('Search by name or review') }}" aria-label="{{ translate('Search by name or review') }}">
                        <button type="submit" class="btn btn--secondary"><i
                                class="tio-search"></i></button>
                    </div>
                </form>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive datatable-custom">
                <table
                    class="table table-borderless table-thead-bordered table-align-middle table-nowrap card-table m-0">
                    <thead class="thead-light">
                    <tr>
                        <th class="border-top-0">{{translate('Image')}}</th>
                        <th class="border-top-0">{{translate('Reviewer Name')}}</th>
                        <th class="border-top-0">{{translate('Designation')}}</th>
                        <th class="border-top-0">{{translate('Reviews')}}</th>
                        <th class="text-center border-top-0">{{translate('Status')}}</th>
                        <th class="text-center border-top-0">{{translate('Action')}}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($reviews as $review)
                        <tr>
                            <td>
                                <img
                                    src="{{ $review->reviewer_image_full_url ?? asset('/public/assets/admin/img/upload-3.png')}}"
                                    data-onerror-image="{{asset('/public/assets/admin/img/upload-3.png')}}"
                                    class="w-50px h-50px min-w-50px rounded onerror-image" alt="">
                            </td>
                            <td>
                                <div class="text--title">
                                    {{ $review->name }}
                                </div>
                            </td>
                            <td>
                                <div class="text--title">
                                    {{ $review->designation }}
                                </div>
                            </td>
                            <td>
                                <div
                                    class="text-wrap line-limit-3  max-w-400px min-w-176px text-title">
                                    {{ $review->review }}
                                </div>
                            </td>
                            <td>
                                <label class="toggle-switch mx-auto toggle-switch-sm">
                                    <input type="checkbox" data-id="status-{{ $review->id }}"
                                           data-type="status"
                                           data-image-on="{{ asset('/public/assets/admin/img/modal/this-criteria-on.png') }}"
                                           data-image-off="{{ asset('/public/assets/admin/img/modal/this-criteria-off.png') }}"
                                           data-title-on="{{ translate('By turning on this review') }} <strong>{{ translate('This review') }}</strong>"
                                           data-title-off="{{ translate('By turning off this review') }} <strong>{{ translate('This review') }}</strong>"
                                           data-text-on="<p>{{ translate('This section will be enabled. You can see this section on your landing page.') }}</p>"
                                           data-text-off="<p>{{ translate('This section will be disabled. You can enable it in the settings') }}</p>"
                                           class="status toggle-switch-input dynamic-checkbox"
                                           id="status-{{$review->id}}"
                                        {{$review->status ? 'checked' : ''}}>
                                    <span class="toggle-switch-label mx-auto">
                                        <span class="toggle-switch-indicator"></span>
                                    </span>
                                </label>
                                <form
                                    action="{{route('admin.business-settings.review-react-status', [$review->id, $review->status ? 0 : 1])}}"
                                    method="get" id="status-{{$review->id}}_form">
                                </form>
                            </td>
                            <td>
                                <div class="btn--container justify-content-center">
                                    <a class="btn action-btn action-btn--edit"
                                       href="{{route('admin.business-settings.review-react-edit', [$review['id']])}}">
                                        <i class="tio-edit"></i>
                                    </a>
                                    <a class="btn action-btn action-btn--delete form-alert"
                                       href="javascript:" data-id="review-{{$review['id']}}"
                                       data-message="{{ translate('Want to delete this review?') }}"
                                       title="{{translate('messages.Delete review')}}"><i
                                            class="tio-delete-outlined"></i>
                                    </a>
                                    <form
                                        action="{{route('admin.business-settings.review-react-delete', [$review['id']])}}"
                                        method="post" id="review-{{$review['id']}}">
                                        @csrf @method('delete')
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if(count($reviews) !== 0)
            <hr>
        @endif
        <div class="page-area">
            {!! $reviews->withQueryString()->links() !!}
        </div>
        @if(count($reviews) === 0)
            <div class="empty--data">
                <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}"
                     alt="public">
                <h5>
                    {{translate('No data found')}}
                </h5>
            </div>
        @endif
    </div>
</div>

<div id="testimonialAdd_section"
     class="custom-offcanvas offcanvas-750 offcanvas-xxl-1120 d-flex flex-column justify-content-between">
    <form action="{{ route('taxvat.store') }}" method="post">
        <div>
            <div
                class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                <div class="py-1">
                    <h3 class="mb-0 line--limit-1">
                        {{ translate('Testimonial Section Preview') }}</h3>
                </div>
                <button type="button"
                        class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary text-dark offcanvas-close fz-15px p-0"
                        aria-label="Close">
                    &times;
                </button>
            </div>
            <div class="custom-offcanvas-body custom-offcanvas-body-100  p-20">
                <section class="common-section-view bg-white border rounded-10 my-xl-2 mx-xl-2">
                    <div class="common-section-inner">
                        <div class="container p-0">
                            <div class="row g-3 align-items-center">
                                <div class="col-xl-4 text-xl-start text-center">
                                    <h2 class="mb-xxl-2 mb-1 fs-24">
                                        {!! \App\CentralLogics\Helpers::highlightWords($testimonial_title?->value ?? 'Stories from Happy $Customers$') !!}
                                    </h2>
                                    <p class="text-title fs-12 mb-xxl-4 mb-xl-3 mb-3 px-xl-0 px-2">
                                        {{$testimonial_sub_title?->value ?? 'Hear from customers and partners who enjoy seamless shopping and fast
                                        delivery.'}}
                                    </p>
                                    <a href="#0"
                                       class="btn btn-primary-white base-bg-cmn fs-14 py-2 px-4 text-white font-weight-bold">
                                        {{$testimonial_button_title?->value ?? 'Get Started'}}
                                    </a>
                                </div>
                                <div class="col-xl-8">
                                    <div class="common-carousel-wrapper mx-xl-4 position-relative">
                                        <div class="testimonial-preview-slide owl-theme owl-carousel">
                                            @php($reviews = \App\CentralLogics\Helpers::cached_list(\App\Models\ReactTestimonial::class))
                                            @if(count($reviews)>0)
                                                @foreach($reviews as $review)
                                                    <div class="items__">
                                                        <div
                                                            class="shadow-testimonial-box border-0 p-xxl-4 p-3 text-center">
                                                            <img
                                                                src="{{ asset('/public/assets/admin/img/icons/testimonial-quote.png') }}"
                                                                alt="" class="mb-20 min-w-40 mx-auto">
                                                            <p class="fs-14 mb-3">{{$review->review}}</p>
                                                            <div
                                                                class="mx-auto w-60px border-bottom mb-3"></div>
                                                            <div class="specialist text-center">
                                                                <img width="42" height="42"
                                                                     src="{{ $review->reviewer_image_full_url ?? asset('/public/assets/admin/img/400x400/alamin-hasan.jpg') }}"
                                                                     alt=""
                                                                     class="rounded-pill w-42 mx-auto min-w-42 mb-2">
                                                                <h2 class="mb-1 fs-14">
                                                                    {{$review?->name}}</h2>
                                                                <p class="mb-0 color-22232466 fs-12">
                                                                    {{ $review?->designation }}</p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            @else
                                                <div class="items__">
                                                    <div
                                                        class="shadow-testimonial-box border-0 p-xxl-4 p-3 text-center">
                                                        <img
                                                            src="{{ asset('/public/assets/admin/img/icons/testimonial-quote.png') }}"
                                                            alt="" class="mb-20 min-w-40 mx-auto">
                                                        <p class="fs-14 mb-3">Ordering through this platform has been a delight — quick delivery, accurate orders, and great support every time.</p>
                                                        <div class="mx-auto w-60px border-bottom mb-3"></div>
                                                        <div class="specialist text-center">
                                                            <img width="42" height="42"
                                                                 src="{{ asset('/public/assets/admin/img/400x400/alamin-hasan.jpg') }}"
                                                                 alt=""
                                                                 class="rounded-pill w-42 mx-auto min-w-42 mb-2">
                                                            <h2 class="mb-1 fs-14">
                                                                Alamin Hasan</h2>
                                                            <p class="mb-0 color-22232466 fs-12">
                                                                Food Specialist</p>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="items__">
                                                    <div
                                                        class="shadow-testimonial-box border-0 p-xxl-4 p-3 text-center">
                                                        <img
                                                            src="{{ asset('/public/assets/admin/img/icons/testimonial-quote.png') }}"
                                                            alt="" class="mb-20 min-w-40 mx-auto">
                                                        <p class="fs-14 mb-3">A smooth experience from browsing to checkout. The variety of stores and the fast delivery keep me coming back.</p>
                                                        <div class="mx-auto w-60px border-bottom mb-3"></div>
                                                        <div class="specialist text-center">
                                                            <img width="42" height="42"
                                                                 src="{{ asset('/public/assets/admin/img/400x400/alamin-hasan.jpg') }}"
                                                                 alt=""
                                                                 class="rounded-pill w-42 mx-auto min-w-42 mb-2">
                                                            <h2 class="mb-1 fs-14">
                                                                Alamin Hasan</h2>
                                                            <p class="mb-0 color-22232466 fs-12">
                                                                Food Specialist</p>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="items__">
                                                    <div
                                                        class="shadow-testimonial-box border-0 p-xxl-4 p-3 text-center">
                                                        <img
                                                            src="{{ asset('/public/assets/admin/img/icons/testimonial-quote.png') }}"
                                                            alt="" class="mb-20 min-w-40 mx-auto">
                                                        <p class="fs-14 mb-3">I love how easy it is to find what I need, place an order, and track it in real time. Highly recommended.</p>
                                                        <div class="mx-auto w-60px border-bottom mb-3"></div>
                                                        <div class="specialist text-center">
                                                            <img width="42" height="42"
                                                                 src="{{ asset('/public/assets/admin/img/400x400/alamin-hasan.jpg') }}"
                                                                 alt=""
                                                                 class="rounded-pill w-42 mx-auto min-w-42 mb-2">
                                                            <h2 class="mb-1 fs-14">
                                                                Alamin Hasan</h2>
                                                            <p class="mb-0 color-22232466 fs-12">
                                                                Food Specialist</p>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="custom-owl-nav z-2">
                                            <button type="button"
                                                    class="custom-prev__ btn border-0 outline-none p-2"><i
                                                    class="tio-chevron-left"></i></button>
                                            <button type="button"
                                                    class="custom-next__ btn border-0 outline-none p-2"><i
                                                    class="tio-chevron-right"></i></button>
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
