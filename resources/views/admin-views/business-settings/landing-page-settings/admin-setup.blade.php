@extends('layouts.admin.app')

@section('title', translate('Admin landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <?php
    use Illuminate\Support\Facades\File;

    $filePath = resource_path('views/layouts/landing/custom/index.blade.php');

    $custom_file = File::exists($filePath);
    ?>

    <div class="content container-fluid tps">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{asset('public/assets/admin/img/outline/landing.svg')}}" alt="">
                    </span>
                    <span>
                        {{ translate('messages.Admin landing pages') }}
                    </span>
                </h1>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
            </div>
        </div>
        <div class="js-nav-scroller hs-nav-scroller-horizontal mb-3">
            @include('admin-views.business-settings.landing-page-settings.top-menu-links.admin-landing-page-links')
        </div>

        @php($config = \App\CentralLogics\Helpers::get_business_settings('landing_page'))
        @php($landing_integration_type = \App\CentralLogics\Helpers::get_business_data('landing_integration_type'))
        @php($redirect_url = \App\CentralLogics\Helpers::get_business_data('landing_page_custom_url'))

        <form id="theme_form" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-website"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Choose admin landing page') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('messages.Setup which types of admin landing page you want to show.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div class="resturant-type-group border bg-white w-100 d-inline-flex gap-3">
                        <label class="form-check form--check flex-grow-1">
                            <input class="form-check-input landing-page"
                                type="radio"
                                name="choose_admin_landing"
                                id="default_landing"
                                value="default"
                                {{ isset($config) && $config ? 'checked' : '' }}>
                            <span class="form-check-label">
                                {{ translate('messages.Default Landing Page') }}
                            </span>
                        </label>

                        <label class="form-check form--check flex-grow-1">
                            <input class="form-check-input landing-page"
                                type="radio"
                                name="choose_admin_landing"
                                id="custom_landing"
                                value="custom"
                                {{ isset($config) && !$config ? 'checked' : '' }}>
                            <span class="form-check-label">
                                {{ translate('messages.Custom Landing Page') }}
                            </span>
                        </label>
                    </div>
                </div>
            </div>

            <div id="custom-landing-page-setup" class="tps-card mb-3" style="{{ isset($config) && $config ? 'display: none' : '' }}">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-settings-outlined"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('How to integrate custom landing page') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('Choose the integration method for your custom landing page, then provide the required information.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div class="resturant-type-group border bg-white w-100 d-inline-flex gap-3 mb-20">
                        <label class="form-check form--check flex-grow-1">
                            <input class="form-check-input" type="radio" value="url" name="landing_integration_via" {{  $landing_integration_type == 'url'?'checked':''  }}>
                            <span class="form-check-label">
                                URL
                            </span>
                        </label>
                        <label class="form-check form--check flex-grow-1">
                            <input class="form-check-input" type="radio" value="file_upload" name="landing_integration_via" {{  $landing_integration_type == 'file_upload'?'checked':''  }}>
                            <span class="form-check-label">
                                {{ translate('File upload') }}
                            </span>
                        </label>
                        <label class="form-check form--check flex-grow-1">
                            <input class="form-check-input" type="radio" value="none" name="landing_integration_via" {{ $landing_integration_type == 'none' ?'checked':'' }}>
                            <span class="form-check-label">
                                {{ translate('None') }}
                            </span>
                        </label>
                    </div>

                    <div class="__input-tab {{  $landing_integration_type == 'url'?'active':''  }}" id="url">
                        <div class="form-group tps-field mb-20">
                            <label class="tps-field__label" for="redirect_url">
                                {{ translate('Landing page url') }}
                                <span class="tio-info text-light-gray fs-16" data-toggle="tooltip"
                                    data-placement="right"
                                    data-original-title="{{ translate('Provide the URL of the landing page where users will be redirected') }}">
                                </span>
                            </label>
                            <input type="text"
                                placeholder="{{ translate('messages.Ex') . ': https://6ammart-web.6amtech.com/' }}"
                                class="form-control h--45px" id="redirect_url" name="redirect_url" value="{{ $redirect_url }}">
                        </div>
                        <div class="tps-note tps-note--info">
                            <i class="tio-lightbulb"></i>
                            <div>
                                <h4 class="font-medium fs-14 mb-2">
                                    {{ translate('messages.If you want to set up your own landing page, please follow the instructions below') }}
                                </h4>
                                <ul class="d-flex flex-column gap-2 mb-0">
                                    <li>
                                        {{ translate('messages.You can add your customized landing page via URL or upload ZIP file of the landing page.') }}
                                    </li>
                                    <li>
                                        {{ translate('messages.To use the URL option, host your landing page, copy the page URL and click Save Information.') }}
                                    </li>
                                    <li>
                                        {{ translate('messages.If you want to Upload your landing page source code file.') }}:
                                        <ol type="a" class="pl-3">
                                            <li>
                                                {{ translate('messages.Create an html file named index.blade.php and insert your landing page design code and make a zip file.') }}
                                            </li>
                                            <li>
                                                {{ translate('messages.Upload the zip file in file upload section and click save information.') }}
                                            </li>
                                        </ol>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="__input-tab {{  $landing_integration_type == 'file_upload'?'active':''  }}" id="file_upload">
                        <div class="mb-20">
                            <h3 class="tps-group__label mb-1">{{ translate('messages.Upload PHP File') }}</h3>
                        </div>
                        <div class="row g-3">
                            <div class="col-lg-6">
                                <div class="tps-note tps-note--info h-100">
                                    <i class="tio-lightbulb"></i>
                                    <div>
                                        <h4 class="text-title fs-14 mb-2">
                                            {{ translate('messages.Instructions') }}
                                        </h4>
                                        <ul class="d-flex flex-column gap-2 mb-0">
                                            <li>
                                                {{ translate('messages.Create an html file named index.blade.php and insert your landing page design code and make a zip file.') }}
                                            </li>
                                            <li>
                                                {{ translate('messages.Upload file must be zip file format in and click save information.') }}
                                            </li>
                                            <li>
                                                {{ translate('messages.Without save the changes Landing page can\'t update properly and you can\'t see the updated preview.') }}
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="__bg-F8F9FC-card text-center">
                                    <div class="file-upload-parent">
                                        <div class="custom-file-upload">
                                            <input type="hidden" name="file_exist" value="{{ $custom_file ? 1 : 0 }}">
                                            <input type="file" accept=".zip" data-max-file-size="{{ $maxUploadSizeMb }}MB" name="file_upload" data-warning-message="{{ translate('messages.Please delete the existing landing page first') }}">
                                            <div class="text-center p-3 p-sm-4">
                                                <div class="mb-20">
                                                    <img width="48" height="48" class="svg" src="{{ asset('/public/assets/admin/img/svg/upload-cloud.svg') }}" alt="">
                                                </div>
                                                <p class="mb-0 fs-14 mb-1 text-title">
                                                    {{ translate('messages.Select a file or Drag & Drop here') }}
                                                    <span class="font-semibold"> {{ translate('Drag & drop') }} </span>
                                                    {{ translate('messages.Here.') }}
                                                </p>
                                                <div class="mb-0 fs-12">{{ translate('Maximum size') }}: {{ $maxUploadSizeMb }} MB</div>
                                                <div class="btn btn-outline-primary font-semibold mt-4 trigger_input_btn">
                                                    {{ translate('messages.Select File') }}
                                                </div>
                                            </div>
                                        </div>
                                        <div class="file-preview-list d-flex flex-column gap-4"></div>
                                        <div id="file-upload-config" data-icon-src="{{ asset('/public/assets/admin/img/file-view.png') }}"></div>
                                        @if($custom_file)
                                        <div id="existing-file-preview" class="file-preview-list_single mt-3 bg-white rounded-10 d-flex align-items-center justify-content-between gap-3 p-3">
                                            <div class="d-flex align-items-center gap-2 overflow-hidden">
                                                <img width="18" class="aspect-1 flex-shrink-0" src="{{ asset('/public/assets/admin/img/file-view.png') }}" alt="">
                                                <span class="fs-12 line--limit-1 fw-medium text-title file_title">index.blade.php</span>
                                            </div>
                                            <button type="button" class="btn p-0 d-flex align-items-center justify-content-center btn-danger btn-circle rounded-circle close_btn delete_btn">
                                                <i class="tio-clear fs-14"></i>
                                            </button>
                                        </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="__input-tab {{ $landing_integration_type == 'none' ?'active':'' }}" id="none">
                        <div class="tps-note tps-note--warn">
                            <i class="tio-info"></i>
                            <span>
                                {{ translate('messages.Without save the changes,') }}
                                <span class="font-semibold">{{ translate('Landing page') }} </span>
                                {{ translate('messages.can\'t update properly and you can\'t see the updated preview.') }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tps-card mb-3">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-visible-outlined"></i></span>
                    <div class="tps-card__titles">
                        @if(isset($config) && !$config && $landing_integration_type == 'none')
                        <h2 class="tps-card__title">{{ translate('Currently you are not using') }}</h2>
                        @else
                        <h2 class="tps-card__title">{{ translate('Currently you are using') }}</h2>
                        @endif
                        @if(isset($config) && $config)
                        <p class="tps-card__subtitle">
                            <span class="font-semibold">{{ (\App\CentralLogics\Helpers::get_business_data('business_name') ?? "6amMart" ) .' '. translate('Default') }} </span>
                            {{ translate('Landing page') }}
                        </p>
                        @else
                            @if($landing_integration_type == 'url')
                                <p class="tps-card__subtitle">
                                    <span class="font-semibold">{{ translate('messages.Custom Landing Page') }} </span>
                                    {{ translate('with a external Landing Page') }}
                                    <span class="font-semibold">URL</span>
                                </p>
                            @elseif($landing_integration_type == 'file_upload')
                                <p class="tps-card__subtitle">
                                    <span class="font-semibold">{{ translate('messages.Custom Landing Page') }}</span>: {{ translate('messages.PHP File.') }}
                                </p>
                            @else
                                <p class="tps-card__subtitle">
                                    {{ translate('Any') }}
                                    <span class="font-semibold">{{ translate('messages.Custom Landing Page') }} </span>
                                    {{ translate('for Admin Landing Page. If anyone search landing page URL they will see') }}
                                    <span class="font-semibold">404 {{ translate('Page') }}</span>
                                </p>
                            @endif
                        @endif
                    </div>
                    <div class="tps-card__aside">
                        <a target="_blank" rel="noopener noreferrer" href="{{ route('home') }}"
                            class="btn btn--primary">
                                {{ translate('Visit Landing Page') }}
                            <i class="tio-open-in-new"></i>
                        </a>
                    </div>
                </div>
            </div>

            <div class="tps-actions--sticky">
                <div class="tps-card">
                    <div class="tps-card__foot">
                        <button type="reset" id="reset_btn" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        <button type="button" class="btn btn--primary min-w-120px form-submit" id="update_setting"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                    </div>
                </div>
            </div>
        </form>
        <form action="{{route('admin.business-settings.delete-custom-landing-page')}}" method="post" id="index_page">
            @csrf @method('delete')
        </form>
    </div>

    <div class="modal fade" id="read-instructions">
        <div class="modal-dialog status-warning-modal max-w-842">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">
                        <span aria-hidden="true" class="tio-clear"></span>
                    </button>
                </div>
                <div class="modal-body px-4 px-md-5 pb-5 pt-0">
                    <div class="single-item-slider owl-carousel">
                        <div class="item">
                            <div class="mb-20">
                                <div class="text-center">
                                    <img src="{{ asset('/public/assets/admin/img/read-instructions.png') }}"
                                        alt="" class="mb-20">
                                    <h5 class="modal-title">
                                        {{ translate('If you want to set up your own landing page, please follow the instructions below') }}
                                    </h5>
                                </div>
                                <ol type="1">
                                    <li>
                                        {{ translate('You can add your customized landing page via URL or upload ZIP file of the landing page.') }}
                                    </li>
                                    <li>
                                        {{ translate('To use the URL option, host your landing page, copy the page URL and click Save Information.') }}
                                    </li>
                                    <li>
                                        {{ translate('If you want to Upload your landing page source code file.') }}

                                        <div class="ms-2 mt-1">
                                            {{ translate('a. Create an html file named') }} <b
                                                class="bg--4 text--primary-2">index.blade.php</b>
                                            {{ translate('and insert your landing page design code and make a zip file.') }}

                                        </div>
                                        <div class="ms-2 mt-1">
                                            {{ translate('B. upload the zip file in file upload section and click save information.') }}
                                        </div>
                                    </li>
                                </ol>
                            </div>
                        </div>

                    </div>
                    <div class="d-flex justify-content-center">
                        <div class="slide-counter"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @include('admin-views.business-settings.landing-page-settings.partial.how-it-work')
@endsection

@push('script_2')
<script src="{{asset('public/assets/admin/js/view-pages/business-settings-landing-page.js')}}"></script>

    <script>

        "use strict";

        $(document).ready(function() {
            $('.landing-page').on('change', function(event) {
                if ($(this).val() == 'custom') {
                    $('#custom-landing-page-setup').slideDown();
                } else {
                    $('#custom-landing-page-setup').slideUp();
                }
            });
            $(document).on('change', 'input[name="file_upload"]', function (e) {
                if ($('#existing-file-preview').length > 0) {
                    e.preventDefault();
                    this.value = '';
                    $('.file-preview-list').empty();

                    toastr.error(
                        "{{ translate('messages.Please delete the existing landing page first') }}",
                        {
                            CloseButton: true,
                            ProgressBar: true
                        }
                    );
                }
            });

             $('.form-submit').on('click', function(){
                $.ajaxSetup({
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    }
                });
                let formData = new FormData(document.getElementById('theme_form'));
                $.ajax({
                    type: 'POST',
                    url: "{{ route('admin.business-settings.update-landing-setup') }}",
                    data: formData,
                    processData: false,
                    contentType: false,
                    xhr: function() {
                        let xhr = new window.XMLHttpRequest();
                        if ($('#inputFile').val()) {
                            $('#progress-bar').show();
                        }

                        xhr.upload.addEventListener("progress", function(e) {
                            if (e.lengthComputable) {
                                let percentage = Math.round((e.loaded * 100) / e.total);
                                $("#uploadProgress").val(percentage);
                                $("#progress-label").text(percentage + "%");
                            }
                        }, false);

                        return xhr;
                    },
                    beforeSend: function() {
                        $('#update_setting').prop('disabled', true);
                    },
                    success: function(response) {
                        if (response.status === 'error') {
                            $('#progress-bar').hide();
                            toastr.error(response.message, {
                                CloseButton: true,
                                ProgressBar: true
                            });
                        } else if (response.status === 'success') {
                            toastr.success(response.message, {
                                CloseButton: true,
                                ProgressBar: true
                            });
                            setTimeout(() => {
                                location.reload();
                            }, 2000);
                        }
                    },
                    error: function (xhr) {
                        $('#progress-bar').hide();

                        if (xhr.status === 413) {
                            const $fileInput = $('input[name="file_upload"]');
                            const $maxFileSize = $('input[name="file_upload"]').data('max-file-size');
                            $fileInput.val('');
                            toastr.error("{{ translate('Uploaded file is too large. Please upload a smaller file.') }} {{ translate('Maximum size') }}: " + $maxFileSize);
                        } else if (xhr.responseJSON?.message) {
                            toastr.error(xhr.responseJSON.message);
                        } else {
                            toastr.error("{{ translate('Something went wrong. Please try again.') }}");
                        }
                    },
                        complete: function() {
                        $('#update_setting').prop('disabled', false);
                    },
                });

            });

        });

        $(document).on('click', '.delete_btn', function () {
            $('#index_page').submit();
        });



        $('#reset_btn').click(function() {
            setTimeout(function(){
                if ($('input[name="choose_admin_landing"]:checked').val() == 'custom') {
                    $('#custom-landing-page-setup').slideDown();
                } else {
                    $('#custom-landing-page-setup').slideUp();
                }
            }, 10);

            $('.file-upload-parent').html(`
                <div class="custom-file-upload">
                    <input type="hidden" name="file_exist" value="{{ $custom_file ? 1 : 0 }}">
                    <input type="file" accept=".zip" data-max-file-size="{{ $maxUploadSizeMb }}MB" name="file_upload" data-warning-message="{{ translate('messages.Please delete the existing landing page first') }}">
                    <div class="text-center p-3 p-sm-4">
                        <div class="mb-20">
                            <img width="48" height="48" class="svg" src="{{ asset('/public/assets/admin/img/svg/upload-cloud.svg') }}" alt="">
                        </div>
                        <p class="mb-0 fs-14 mb-1 text-title">
                            {{ translate('messages.Select a file or Drag & Drop here') }}
                            <span class="font-semibold"> {{ translate('Drag & drop') }} </span>
                            {{ translate('messages.Here.') }}
                        </p>
                        <div class="mb-0 fs-12">
                            {{ translate('Maximum size') }}: {{ $maxUploadSizeMb }} MB
                        </div>
                        <div class="btn btn-outline-primary font-semibold mt-4 trigger_input_btn">
                            {{ translate('messages.Select File') }}
                        </div>
                    </div>
                </div>
                <div class="file-preview-list d-flex flex-column gap-4"></div>
                <div id="file-upload-config" data-icon-src="{{ asset('/public/assets/admin/img/file-view.png') }}"></div>
                @if($custom_file)
                <div id="existing-file-preview" class="file-preview-list_single mt-3 bg-white rounded-10 d-flex align-items-center justify-content-between gap-3 p-3">
                    <div class="d-flex align-items-center gap-2 overflow-hidden">
                        <img width="18" class="aspect-1 flex-shrink-0" src="{{ asset('/public/assets/admin/img/file-view.png') }}" alt="">
                        <span class="fs-12 line--limit-1 fw-medium text-title file_title">index.blade.php</span>
                    </div>
                    <button type="button" class="btn p-0 d-flex align-items-center justify-content-center btn-danger btn-circle rounded-circle close_btn delete_btn">
                        <i class="tio-clear fs-14"></i>
                    </button>
                </div>
                @endif
            `);

            initializeFileUploads();
            setupTriggerInputs();

            $(`.__input-tab`).removeClass('active')
            $(`#{{ $landing_integration_type }}`).addClass('active')
        })


    </script>
@endpush
