@extends('layouts.vendor.app')

{{-- Add and edit share this page. Data: DeliveryManController::index() / edit() -- is_edit,
     delivery_man (null on add), identity_images, zones, selected_zone_id. --}}

@section('title', $is_edit ? translate('Update delivery man') : translate('Add new delivery man'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title text-break">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/deliveryman.svg') }}" alt="">
                    </span>
                    <span>{{ $is_edit ? translate('Update delivery man') : translate('Add new delivery man') }}</span>
                </h1>
            </div>
            <a href="{{ route('vendor.delivery-man.list') }}" class="btn btn--reset">
                <i class="tio-arrow-backward"></i> {{ translate('messages.Back') }}
            </a>
        </div>

        <form class="validate-form global-ajax-form row g-3" id="deliveryman-form" action="{{ $is_edit ? route('vendor.delivery-man.update', $delivery_man->id) : route('vendor.delivery-man.store') }}" method="post" enctype="multipart/form-data">
            @csrf

            <div class="col-lg-8">
                <div class="tps-card h-100">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-user-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Basic information') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Who this delivery man is and the zone they deliver in.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="tps-field form-group mb-0 error-wrapper">
                                    <label class="tps-field__label" for="f-name">{{ translate('First name') }} <span class="tps-req">*</span></label>
                                    <input type="text" name="f_name" id="f-name" class="form-control" placeholder="{{ translate('messages.Ex') }}: John" value="{{ $delivery_man->f_name ?? '' }}" maxlength="100" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field form-group mb-0 error-wrapper">
                                    <label class="tps-field__label" for="l-name">{{ translate('Last name') }}</label>
                                    <input type="text" name="l_name" id="l-name" class="form-control" placeholder="{{ translate('messages.Ex') }}: Doe" value="{{ $delivery_man->l_name ?? '' }}" maxlength="100">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="deliveryman-email">{{ translate('messages.email') }} <span class="tps-req">*</span></label>
                                    <input type="email" name="email" id="deliveryman-email" class="form-control"
                                           placeholder="{{ translate('messages.Ex') }}: ex@example.com" value="{{ $delivery_man->email ?? '' }}" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                @include('vendor-views.partials._staff_zone', ['label_class' => 'tps-field__label', 'required_class' => 'tps-req', 'zone_hint' => translate('messages.This delivery man carries the orders of every self-delivery store of yours in this zone.')])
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
                            <h2 class="tps-card__title">{{ translate('messages.Deliveryman image') }} <span class="text-danger">*</span></h2>
                            <p class="tps-card__subtitle">{{ $is_edit ? translate('Leave it as is to keep the current photo.') : translate('Upload delivery man image') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body" id="deliveryman-image">
                        @include('admin-views.partials._image-uploader', [
                            'id' => 'image-input',
                            'name' => 'image',
                            'ratio' => '1:1',
                            'isRequired' => ! $is_edit,
                            'existingImage' => $is_edit ? $delivery_man->image_full_url : null,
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
                            <p class="tps-card__subtitle">{{ translate('The document used to verify this delivery man.') }}</p>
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
                                            <option value="passport" {{ ($delivery_man->identity_type ?? '') == 'passport' ? 'selected' : '' }}>{{ translate('Passport') }}</option>
                                            <option value="driving_license" {{ ($delivery_man->identity_type ?? '') == 'driving_license' ? 'selected' : '' }}>{{ translate('messages.Driving license') }}</option>
                                            <option value="nid" {{ ($delivery_man->identity_type ?? '') == 'nid' ? 'selected' : '' }}>NID</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="tps-field form-group mb-0">
                                        <label class="tps-field__label" for="identity_number">{{ translate('Identity number') }} <span class="tps-req">*</span></label>
                                        <input type="text" name="identity_number" id="identity_number" class="form-control"
                                               placeholder="{{ translate('messages.Ex') }}: DH-23434-LS" value="{{ $delivery_man->identity_number ?? '' }}" maxlength="30" required>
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
                                                            <img class="img--100 rounded border" style="width: 100%; margin: 0px auto; vertical-align: middle;" src="{{ $delivery_man['identity_image_full_url'][$key] ?? '' }}" alt="">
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

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-lock-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Account information') }}</h2>
                            <p class="tps-card__subtitle">{{ $is_edit ? translate('The phone number this delivery man signs in with. Leave both password fields empty to keep the current password.') : translate('The phone number and password this delivery man signs in with.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="tps-field form-group mb-0">
                                    <label class="tps-field__label" for="phone">{{ translate('Phone') }} <span class="tps-req">*</span></label>
                                    <input type="tel" id="phone" name="phone" class="form-control"
                                           placeholder="{{ translate('messages.Ex') }}: 017********" value="{{ $delivery_man->phone ?? '' }}" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="tps-field form-group mb-0 js-form-message">
                                    <label class="tps-field__label" for="signupSrPassword">
                                        {{ $is_edit ? translate('New password') : translate('messages.password') }}
                                        @unless($is_edit)<span class="tps-req">*</span>@endunless
                                        <span data-toggle="tooltip" data-placement="right"
                                              data-original-title="{{ translate('Use at least one uppercase letter, one lowercase letter, one number and one symbol.') }} {{ translate('Minimum characters') }}: 8"><i class="tio-info text-muted"></i></span>
                                    </label>
                                    <div class="tps-input-wrap">
                                        <input type="password" class="form-control" name="password"
                                               id="signupSrPassword" pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}" autocomplete="new-password"
                                               title="{{ translate('Use at least one uppercase letter, one lowercase letter, one number and one symbol.') }} {{ translate('Minimum characters') }}: 8"
                                               placeholder="{{ translate('Minimum characters') }}: 8+" {{ $is_edit ? '' : 'required' }}>
                                        <button type="button" class="tps-input-action tps-toggle-secret"
                                                data-target="#signupSrPassword" aria-label="{{ translate('Show value') }}">
                                            <i class="tio-visible"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="tps-field form-group mb-0 js-form-message">
                                    <label class="tps-field__label" for="signupSrConfirmPassword">
                                        {{ translate('Confirm password') }}
                                        @unless($is_edit)<span class="tps-req">*</span>@endunless
                                    </label>
                                    <div class="tps-input-wrap">
                                        <input type="password" class="form-control" name="confirmPassword"
                                               id="signupSrConfirmPassword" pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}" autocomplete="new-password"
                                               title="{{ translate('Use at least one uppercase letter, one lowercase letter, one number and one symbol.') }} {{ translate('Minimum characters') }}: 8"
                                               placeholder="{{ translate('Minimum characters') }}: 8+" {{ $is_edit ? '' : 'required' }}>
                                        <button type="button" class="tps-input-action tps-toggle-secret"
                                                data-target="#signupSrConfirmPassword" aria-label="{{ translate('Show value') }}">
                                            <i class="tio-visible"></i>
                                        </button>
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

        const $deliverymanForm = $('#deliveryman-form');
        const savedIdentityImages = $('#coba .existing_image').clone();

        @if ($is_edit)
            $('#deliveryman-image .upload-file-img').data('default-src', @json($delivery_man->image_full_url));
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
            $('<input type="hidden" name="delete_identity_image[]">').val($(this).data('img')).appendTo($deliverymanForm);
            initSpatanImagePicker();
        });

        $('#reset_btn').on('click', function () {
            $deliverymanForm.find('input[name="delete_identity_image[]"]').remove();
            $('#coba').empty().append(savedIdentityImages.clone());
            initSpatanImagePicker();
            setTimeout(function () {
                $deliverymanForm.find('.js-select2-custom').trigger('change');
            });
        });
    </script>
@endpush
