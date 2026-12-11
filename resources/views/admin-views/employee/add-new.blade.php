@extends('layouts.admin.app')
@section('title', translate('Employee add'))
@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/role.png') }}" alt="">
                    </span>
                    <span>{{ translate('messages.Add new employee') }}</span>
                </h1>
            </div>
            <a href="{{ route('admin.users.employee.list') }}" class="btn btn--reset">
                <i class="tio-arrow-backward"></i> {{ translate('messages.Back') }}
            </a>
        </div>

        <form action="{{ route('admin.users.employee.store') }}" method="post" enctype="multipart/form-data" class="js-validate row g-3">
            @csrf

            <div class="col-lg-8">
                <div class="tps-card h-100">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-user-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('General information') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Who this employee is, the zone they work in and the role that decides what they can open.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="tps-field js-form-message">
                                    <label class="tps-field__label" for="fname">{{ translate('First name') }} <span class="tps-req">*</span></label>
                                    <input type="text" name="f_name" class="form-control" id="fname"
                                           placeholder="{{ translate('messages.Ex') }}: John" value="{{ old('f_name') }}" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field js-form-message">
                                    <label class="tps-field__label" for="lname">{{ translate('Last name') }}</label>
                                    <input type="text" name="l_name" class="form-control" id="lname"
                                           placeholder="{{ translate('messages.Ex') }}: Doe" value="{{ old('l_name') }}">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field js-form-message">
                                    <label class="tps-field__label" for="zone_id">{{ translate('messages.Zone') }}</label>
                                    <select name="zone_id" id="zone_id" class="form-control js-select2-custom">
                                        @if (!auth('admin')?->user()?->zone_id)
                                            <option value="" {{ old('zone_id') ? '' : 'selected' }}>{{ translate('All') }}</option>
                                        @endif
                                        @foreach ($zones as $zone)
                                            <option value="{{ $zone['id'] }}" {{ old('zone_id') == $zone['id'] ? 'selected' : '' }}>{{ $zone['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="tps-field js-form-message">
                                    <label class="tps-field__label" for="role_id">{{ translate('messages.Role') }} <span class="tps-req">*</span></label>
                                    <select class="form-control js-select2-custom w-100" name="role_id" id="role_id" required>
                                        <option value="" {{ old('role_id') ? '' : 'selected' }} disabled>{{ translate('Select role') }}</option>
                                        @foreach ($roles as $role)
                                            <option value="{{ $role->id }}" {{ old('role_id') == $role->id ? 'selected' : '' }}>{{ $role->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="tps-field js-form-message">
                                    <label class="tps-field__label" for="phone">{{ translate('Phone') }} <span class="tps-req">*</span></label>
                                    <input type="tel" name="phone" value="{{ old('phone') }}" class="form-control"
                                           id="phone" placeholder="{{ translate('messages.Ex') }}: +88017********" required>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="tps-card h-100 d-flex flex-column">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-image"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('messages.Employee image') }} <span class="text-danger">*</span></h2>
                            <p class="tps-card__subtitle">{{ translate('Shown beside this employee\'s name across the panel.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body flex-grow-1 d-flex flex-column justify-content-center">
                        @include('admin-views.partials._image-uploader', [
                            'id' => 'image-input',
                            'name' => 'image',
                            'ratio' => '1:1',
                            'isRequired' => true,
                            'existingImage' => '',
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
                        <span class="tps-card__brand"><i class="tio-lock-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Account information') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The email and password this employee signs in with.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="tps-field js-form-message">
                                    <label class="tps-field__label" for="email">{{ translate('messages.email') }} <span class="tps-req">*</span></label>
                                    <input type="email" name="email" value="{{ old('email') }}" class="form-control"
                                           id="email" placeholder="{{ translate('messages.Ex') }}: ex@example.com" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="tps-field js-form-message">
                                    <label class="tps-field__label" for="signupSrPassword">
                                        {{ translate('messages.password') }} <span class="tps-req">*</span>
                                        <span data-toggle="tooltip" data-placement="top"
                                              data-original-title="{{ translate('Use at least one uppercase letter, one lowercase letter, one number and one symbol.') }} {{ translate('Minimum characters') }}: 8"><i class="tio-info text-muted"></i></span>
                                    </label>
                                    <div class="tps-input-wrap">
                                        <input type="password" class="form-control" name="password" id="signupSrPassword"
                                               pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}" autocomplete="new-password"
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
                                        <input type="password" class="form-control" name="confirmPassword" id="signupSrConfirmPassword"
                                               pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}" autocomplete="new-password"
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
                        <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-checkmark-circle-outlined"></i> {{ translate('messages.Submit') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin') }}/js/view-pages/employee.js"></script>
    @include('admin-views.business-settings.partials.third-party-scripts')
    <script>
        "use strict";
        $('#reset_btn').on('click', function () {
            const form = this.form;
            setTimeout(function () {
                $(form).find('.js-select2-custom').trigger('change');
            });
        });
    </script>
@endpush
