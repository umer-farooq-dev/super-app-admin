@extends('layouts.admin.app')

@section('title', translate('Add new deliveryman'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title text-break">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/delivery-man.svg') }}" alt="">
                </span>
                <span>{{ translate('Add new deliveryman') }}</span>
            </h1>
        </div>

        <form class="validate-form global-ajax-form row g-3" action="{{ route('admin.users.delivery-man.store') }}" method="post" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="serve_for[]" value="delivery">

            <div class="col-lg-8">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-user-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Basic information') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Who this deliveryman is, how they are paid and where they work.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="dm_f_name">{{ translate('First name') }} <span class="tps-req">*</span></label>
                                    <input type="text" id="dm_f_name" name="f_name" class="form-control"
                                        placeholder="{{ translate('messages.Ex') }}: John" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="dm_l_name">{{ translate('Last name') }} <span class="tps-req">*</span></label>
                                    <input type="text" id="dm_l_name" name="l_name" class="form-control"
                                        placeholder="{{ translate('messages.Ex') }}: Doe" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="dm_email">{{ translate('messages.email') }} <span class="tps-req">*</span></label>
                                    <input type="email" id="dm_email" name="email" class="form-control"
                                        placeholder="{{ translate('messages.Ex') }}: ex@example.com" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="dm_earning">{{ translate('Deliveryman type') }} <span class="tps-req">*</span></label>
                                    <select id="dm_earning" name="earning" data-placeholder="{{ translate('messages.Select deliveryman type') }}" required class="form-control js-select2-custom">
                                        <option value="" readonly="true" hidden="true">{{ translate('messages.Select deliveryman type') }}</option>
                                        <option value="1">{{ translate('Freelancer') }}</option>
                                        <option value="0">{{ translate('Salary based') }}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="dm_zone">{{ translate('Select zone') }} <span class="tps-req">*</span></label>
                                    <select id="dm_zone" name="zone_id" class="form-control js-select2-custom" required
                                        data-placeholder="{{ translate('Select zone') }}">
                                        <option value="" readonly="true" hidden="true">{{ translate('Select zone') }}</option>
                                        @foreach (\App\CentralLogics\Helpers::zones_dropdown() as $zone)
                                            @if (auth('admin')?->user()?->zone_id)
                                                @if (auth('admin')->user()->zone_id == $zone->id)
                                                    <option value="{{ $zone->id }}" selected>{{ $zone->name }}</option>
                                                @endif
                                            @else
                                                <option value="{{ $zone->id }}">{{ $zone->name }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="dm_vehicle">{{ translate('Select vehicle') }} <span class="tps-req">*</span></label>
                                    <select id="dm_vehicle" name="vehicle_id" class="form-control js-select2-custom" required
                                        data-placeholder="{{ translate('Select vehicle') }}">
                                        <option value="" readonly="true" hidden="true">{{ translate('Select vehicle') }}</option>
                                        @foreach (\App\CentralLogics\Helpers::cached_list(\App\Models\DMVehicle::class, ['status' => 1]) as $v)
                                            <option value="{{ $v->id }}">{{ $v->type }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-sm-6" id="ref_code" hidden>
                                <div class="tps-field">
                                    <label class="tps-field__label" for="referral_code">{{ translate('Referral code') }} <span class="tps-opt">({{ translate('Optional') }})</span></label>
                                    <input type="text" name="referral_code" id="referral_code" class="form-control"
                                        placeholder="{{ translate('messages.Ex') }}: STAKXPFIDK" value="">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-image"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Deliveryman image') }} <span class="text-danger">*</span></h2>
                            <p class="tps-card__subtitle">{{ translate('Customers see this photo while the deliveryman is on their order.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        @include('admin-views.partials._image-uploader', [
                            'id' => 'image-input',
                            'name' => 'image',
                            'ratio' => '1:1',
                            'isRequired' => false,
                            'existingImage' => null,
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
                            <p class="tps-card__subtitle">{{ translate('The document used to verify this deliveryman.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="tps-group">
                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <div class="tps-field">
                                        <label class="tps-field__label" for="dm_identity_type">{{ translate('Identity type') }} <span class="tps-req">*</span></label>
                                        <select id="dm_identity_type" required name="identity_type" data-placeholder="{{ translate('messages.Select identity type') }}" class="form-control js-select2-custom">
                                            <option value="" readonly="true" hidden="true">{{ translate('messages.Select identity type') }}</option>
                                            <option value="passport">{{ translate('Passport') }}</option>
                                            <option value="driving_license">{{ translate('messages.Driving license') }}</option>
                                            <option value="nid">NID</option>
                                            <option value="store_id">{{ translate('messages.Store ID') }}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="tps-field">
                                        <label class="tps-field__label" for="dm_identity_number">{{ translate('Identity number') }} <span class="tps-req">*</span></label>
                                        <input type="text" id="dm_identity_number" name="identity_number" class="form-control"
                                            placeholder="{{ translate('messages.Ex') }}: DH-23434-LS" required>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="tps-group">
                            <div class="tps-field">
                                <span class="tps-field__label">{{ translate('Identity image') }} <span class="tps-req">*</span></span>
                                <small class="tps-field__hint mt-0">JPG, JPEG, PNG, GIF, WEBP · {{ MAX_FILE_SIZE }} MB · 2:1</small>
                                <div class="identity_documnet_body multiple_coba-img tabs-slide-wrap position-relative">
                                    <div class="tabs-inner pt-3 d-flex gap-3 identity_documnet_wrap" id="coba"></div>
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
                            <p class="tps-card__subtitle">{{ translate('The phone number and password this deliveryman signs in with.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="tps-field">
                                    <label class="tps-field__label" for="phone">{{ translate('Phone') }} <span class="tps-req">*</span></label>
                                    <input type="tel" id="phone" name="phone" class="form-control"
                                        placeholder="{{ translate('messages.Ex') }}: 017********" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="tps-field js-form-message">
                                    <label class="tps-field__label" for="signupSrPassword">
                                        {{ translate('messages.password') }} <span class="tps-req">*</span>
                                        <span data-toggle="tooltip" data-placement="right"
                                            data-original-title="{{ translate('Use at least one uppercase letter, one lowercase letter, one number and one symbol.') }} {{ translate('Minimum characters') }}: 8"><i class="tio-info text-muted"></i></span>
                                    </label>
                                    <div class="tps-input-wrap">
                                        <input type="password" class="form-control" name="password"
                                            id="signupSrPassword" pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}"
                                            autocomplete="new-password"
                                            title="{{ translate('Use at least one uppercase letter, one lowercase letter, one number and one symbol.') }} {{ translate('Minimum characters') }}: 8"
                                            placeholder="{{ translate('Minimum characters') }}: 8+" required>
                                        <button type="button" class="tps-input-action tps-toggle-secret"
                                            data-target="#signupSrPassword" aria-label="{{ translate('Show value') }}">
                                            <i class="tio-visible"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="tps-field js-form-message">
                                    <label class="tps-field__label" for="signupSrConfirmPassword">{{ translate('Confirm password') }} <span class="tps-req">*</span></label>
                                    <div class="tps-input-wrap">
                                        <input type="password" class="form-control" name="confirmPassword"
                                            id="signupSrConfirmPassword" pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}"
                                            autocomplete="new-password"
                                            title="{{ translate('Use at least one uppercase letter, one lowercase letter, one number and one symbol.') }} {{ translate('Minimum characters') }}: 8"
                                            placeholder="{{ translate('Minimum characters') }}: 8+" required>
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
                        <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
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

        function initIdentityPicker() {
            $("#coba").empty().spartanMultiImagePicker({
                fieldName: 'identity_image[]',
                maxCount: 5,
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

        function syncReferralField() {
            const isFreelancer = $('select[name="earning"]').val() === '1';
            $('#ref_code').prop('hidden', !isFreelancer);
            if (!isFreelancer) {
                $('#referral_code').val('');
            }
        }

        $(function () {
            initIdentityPicker();
            syncReferralField();
        });

        $('select[name="earning"]').on('change', syncReferralField);

        $('#reset_btn').on('click', function () {
            const $form = $(this.form);
            initIdentityPicker();
            setTimeout(function () {
                $form.find('.js-select2-custom').trigger('change');
            });
        });

        $(document).on('submit', 'form', function (e) {
            let identity_image = 0;

            $(this).find('input[name="identity_image[]"]').each(function () {
                if ($(this).val()) identity_image++;
            });

            if (identity_image === 0) {
                e.preventDefault();
                e.stopImmediatePropagation();
                toastr.error(`{{ translate('messages.Please upload at least one identity image') }}`, {
                    closeButton: true,
                    progressBar: true
                });
                return false;
            }
        });
    </script>
@endpush
