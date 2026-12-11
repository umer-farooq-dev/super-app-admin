@extends('layouts.vendor.app')

{{-- Add and edit share this page. Data: DriverController::formData() -- is_edit, driver (null on
     add), identity_images, zones, selected_zone_id. --}}

@section('title', $is_edit ? translate('Update driver') : translate('Add new driver'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title text-break">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/car.svg') }}" alt="">
                    </span>
                    <span>{{ $is_edit ? translate('Update driver') : translate('Add new driver') }}</span>
                </h1>
            </div>
            <a href="{{ route('vendor.driver.list') }}" class="btn btn--reset">
                <i class="tio-arrow-backward"></i> {{ translate('messages.Back') }}
            </a>
        </div>

        <form class="validate-form global-ajax-form row g-3" id="driver-form" action="{{ $is_edit ? route('vendor.driver.edit', $driver->id) : route('vendor.driver.create') }}" method="post" enctype="multipart/form-data">
            @csrf

            <div class="col-lg-8">
                <div class="tps-card h-100">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-user-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Basic information') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Who this driver is and the zone they drive in.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="tps-field form-group mb-0 error-wrapper">
                                    <label class="tps-field__label" for="first-name">{{ translate('First name') }} <span class="tps-req">*</span></label>
                                    <input type="text" name="first_name" id="first-name" class="form-control" placeholder="{{ translate('messages.Ex') }}: John" value="{{ $driver->first_name ?? '' }}" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field form-group mb-0 error-wrapper">
                                    <label class="tps-field__label" for="last-name">{{ translate('Last name') }} <span class="tps-req">*</span></label>
                                    <input type="text" name="last_name" id="last-name" class="form-control" placeholder="{{ translate('messages.Ex') }}: Doe" value="{{ $driver->last_name ?? '' }}" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="driver-email">{{ translate('messages.email') }} <span class="tps-req">*</span></label>
                                    <input type="email" name="email" id="driver-email" class="form-control"
                                           placeholder="{{ translate('messages.Ex') }}: ex@example.com" value="{{ $driver->email ?? '' }}" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="phone">{{ translate('Phone') }} <span class="tps-req">*</span></label>
                                    <input type="tel" id="phone" name="phone" class="form-control"
                                           placeholder="{{ translate('messages.Ex') }}: 017********" value="{{ $driver->phone ?? '' }}" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                @include('vendor-views.partials._staff_zone', ['label_class' => 'tps-field__label', 'required_class' => 'tps-req', 'zone_hint' => translate('messages.This driver drives for every Rental provider of yours in this zone.')])
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="tps-card h-100">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-image"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Driver image') }} <span class="text-danger">*</span></h2>
                            <p class="tps-card__subtitle">{{ $is_edit ? translate('Leave it as is to keep the current photo.') : translate('Upload driver image') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body" id="driver-image">
                        @include('admin-views.partials._image-uploader', [
                            'id' => 'image-input',
                            'name' => 'image',
                            'ratio' => '1:1',
                            'isRequired' => ! $is_edit,
                            'existingImage' => $is_edit ? $driver->image_full_url : null,
                            'imageExtension' => IMAGE_EXTENSION,
                            'imageFormat' => IMAGE_FORMAT,
                            'maxSize' => MAX_FILE_SIZE,
                        ])
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-verified-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Identity information') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The document used to verify this driver.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="tps-group">
                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <div class="tps-field form-group mb-0">
                                        <label class="tps-field__label" for="identity_type">{{ translate('Identity type') }} <span class="tps-req">*</span></label>
                                        <select required name="identity_type" id="identity_type" data-placeholder="{{ translate('messages.Select identity type') }}" class="form-control js-select2-custom">
                                            <option value="" readonly="true" hidden="true">{{ translate('messages.Select identity type') }}</option>
                                            <option value="passport" {{ ($driver->identity_type ?? '') == 'passport' ? 'selected' : '' }}>{{ translate('Passport') }}</option>
                                            <option value="driving_license" {{ ($driver->identity_type ?? '') == 'driving_license' ? 'selected' : '' }}>{{ translate('messages.Driving license') }}</option>
                                            <option value="nid" {{ ($driver->identity_type ?? '') == 'nid' ? 'selected' : '' }}>NID</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="tps-field form-group mb-0">
                                        <label class="tps-field__label" for="identity_number">{{ translate('Identity number') }} <span class="tps-req">*</span></label>
                                        <input type="text" name="identity_number" id="identity_number" class="form-control"
                                               placeholder="{{ translate('messages.Ex') }}: DH-23434-LS" value="{{ $driver->identity_number ?? '' }}" required>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="tps-group">
                            <div class="tps-field">
                                <span class="tps-field__label">{{ translate('Identity image') }}</span>
                                <small class="tps-field__hint mt-0">JPG, JPEG, PNG, GIF, WEBP · {{ MAX_FILE_SIZE }} MB · 2:1</small>
                                <div class="identity_documnet_body multiple_coba-img tabs-slide-wrap position-relative">
                                    <div class="tabs-inner pt-3 d-flex gap-3 identity_documnet_wrap" id="coba">
                                        @if ($is_edit)
                                            @foreach ($identity_images as $key => $img)
                                                <div class="spartan_item_wrapper size--md existing_image" id="existing_image_{{ $key }}">
                                                    <div style="position: relative;">
                                                        <label class="file_upload" style="width: 100%; height: 100px; border: 2px dashed #ddd; border-radius: 3px; cursor: pointer; text-align: center; overflow: hidden; padding: 5px; margin-top: 5px; margin-bottom : 5px; position : relative; display: flex; align-items: center; margin: auto; justify-content: center; flex-direction: column;">
                                                            <img class="img--100 rounded border" style="width: 100%; margin: 0px auto; vertical-align: middle;" src="{{ $driver['identity_image_full_url'][$key] ?? '' }}" alt="">
                                                            <a href="javascript:void(0)" style="right: 3px; top: 3px; background: transparent; border-radius: 3px; width: 30px; height: 30px; line-height: 30px; text-align: center; text-decoration: none; color: rgb(255, 7, 0); position: absolute !important;" data-key="{{ $key }}" data-img="{{ is_array($img) ? $img['img'] : $img }}" class="spartan_remove_row remove-existing-image-btn"><i class="tio-add-to-trash"></i></a>
                                                        </label>
                                                    </div>
                                                </div>
                                            @endforeach
                                        @endif
                                    </div>
                                    <div class="arrow-area">
                                        <div class="button-prev align-items-center">
                                            <button type="button"
                                                class="btn btn-click-prev mr-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                                                <i class="tio-chevron-left fs-24"></i>
                                            </button>
                                        </div>
                                        <div class="button-next align-items-center pt-5">
                                            <button type="button"
                                                class="btn btn-click-next ml-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                                                <i class="tio-chevron-right fs-24"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 tps-actions--sticky">
                <div class="tps-card">
                    <div class="tps-card__foot">
                        <button type="reset" id="reset_btn" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        @if ($is_edit)
                            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Update') }}</button>
                        @else
                            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-checkmark-circle-outlined"></i> {{ translate('messages.Submit') }}</button>
                        @endif
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/spartan-multi-image-picker.js') }}"></script>
    @include('admin-views.business-settings.partials.third-party-scripts')
    <script>
        "use strict";

        const $driverForm = $('#driver-form');
        const savedIdentityImages = $('#coba .existing_image').clone();

        @if ($is_edit)
            $('#driver-image .upload-file-img').data('default-src', @json($driver->image_full_url));
        @endif

        function initSpatanImagePicker() {
            let existingImages = $("#coba .existing_image").detach();
            let newCoba = $('<div class="tabs-inner pt-3 d-flex gap-3 identity_documnet_wrap" id="coba"></div>');
            $("#coba").replaceWith(newCoba);
            newCoba.append(existingImages);

            let maxCount = 5 - existingImages.length;

            if (maxCount > 0) {
                newCoba.spartanMultiImagePicker({
                    fieldName: 'identity_image[]',
                    maxCount: maxCount,
                    rowHeight: '120px',
                    groupClassName: 'spartan_item_wrapper size--md',
                    maxFileSize: {{ MAX_FILE_SIZE }} * 1024 * 1024,
                    placeholderImage: {
                        image: '{{ asset('public/assets/admin/img/400x400/coba-placeholder.png') }}',
                        width: '100%'
                    },
                    dropFileLabel: "Drop Here",
                    onExtensionErr: function () {
                        toastr.error('{{ translate('Please upload a file in a supported format') . ': PNG, JPG' }}', {
                            CloseButton: true,
                            ProgressBar: true
                        });
                    },
                    onSizeErr: function () {
                        toastr.error('{{ translate('messages.File size too big') }}', {
                            CloseButton: true,
                            ProgressBar: true
                        });
                    }
                });
            }
        }

        $(function () {
            initSpatanImagePicker();
        });

        $(document).on('click', '.remove-existing-image-btn', function () {
            $('#existing_image_' + $(this).data('key')).remove();
            $('<input type="hidden" name="delete_identity_image[]">').val($(this).data('img')).appendTo($driverForm);
            initSpatanImagePicker();
        });

        $('#reset_btn').on('click', function () {
            $driverForm.find('input[name="delete_identity_image[]"]').remove();
            $('#coba').empty().append(savedIdentityImages.clone());
            initSpatanImagePicker();
            setTimeout(function () {
                $driverForm.find('.js-select2-custom').trigger('change');
            });
        });
    </script>
@endpush
