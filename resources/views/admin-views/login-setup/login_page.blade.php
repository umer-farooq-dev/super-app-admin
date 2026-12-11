@extends('layouts.admin.app')

@section('title',translate('Login page setup'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/app.svg') }}" alt="">
                </span>
                <span>{{ translate('Login Setup') }}</span>
            </h1>
        </div>

        <ul class="nav nav-tabs border-0 nav--tabs nav--pills mb-4">
            <li class="nav-item">
                <a class="nav-link active" href="{{ route('admin.business-settings.login-settings.index') }}">{{ translate('Customer Login') }}</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="{{ route('admin.business-settings.login_url_page') }}">{{ translate('panel login page Url') }}</a>
            </li>
        </ul>

        <form action="{{ route('admin.business-settings.login-settings.update') }}" method="post" id="login-settings-form" class="row g-3">
            @csrf
            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-user-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Choose How to Login') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Customers can sign in to the app and website with the methods you turn on here.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="tps-note tps-note--warn mb-3">
                            <i class="tio-info"></i>
                            <div>
                                <p>{{ translate('messages.At least one login method must stay active, or customers cannot log in.') }}</p>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-lg-4 col-sm-6">
                                <label class="tps-choice tps-choice--check">
                                    <input type="checkbox" class="login-option-type" name="manual_login_status" id="customer-manual-login" value="1" {{ (isset($data['manual_login_status']) && $data['manual_login_status'] == '1') ? 'checked' : '' }}>
                                    <span class="tps-choice__box">
                                        <span class="tps-choice__mark"></span>
                                        <span>
                                            <span class="tps-choice__title">{{ translate('messages.Manual Login') }}</span>
                                        </span>
                                    </span>
                                </label>
                            </div>
                            <div class="col-lg-4 col-sm-6">
                                <label class="tps-choice tps-choice--check">
                                    <input type="checkbox" class="login-option-type" name="otp_login_status" id="customer-otp-login" value="1" {{ (isset($data['otp_login_status']) && $data['otp_login_status'] == '1') ? 'checked' : '' }}>
                                    <span class="tps-choice__box">
                                        <span class="tps-choice__mark"></span>
                                        <span>
                                            <span class="tps-choice__title d-flex align-items-center gap-1">
                                                {{ translate('messages.OTP Login') }}
                                                <span data-toggle="tooltip" data-placement="top"
                                                      data-original-title="{{ translate('messages.With OTP Login, customers can log in using their phone number without password. To enable this feature') . ' ' . translate('messages.Configure SMS Setup') . ' ' . translate('messages.Here.') }}">
                                                    <i class="tio-info text-muted"></i>
                                                </span>
                                                <a href="{{ route('admin.business-settings.third-party.sms-module') }}" target="_blank" class="text-primary" data-toggle="tooltip" data-placement="top"
                                                   data-original-title="{{ translate('messages.Configure SMS Setup') }}"><i class="tio-launch"></i></a>
                                            </span>
                                        </span>
                                    </span>
                                </label>
                            </div>
                            <div class="col-lg-4 col-sm-6">
                                <label class="tps-choice tps-choice--check">
                                    <input type="checkbox" class="login-option-type" name="social_login_status" id="customer-social-login" value="1" {{ (isset($data['social_login_status']) && $data['social_login_status'] == '1') ? 'checked' : '' }}>
                                    <span class="tps-choice__box">
                                        <span class="tps-choice__mark"></span>
                                        <span>
                                            <span class="tps-choice__title d-flex align-items-center gap-1">
                                                {{ translate('messages.Social Media Login') }}
                                                <span data-toggle="tooltip" data-placement="top"
                                                      data-original-title="{{ translate('messages.With Social Login, customers can log in using social media accounts. To enable this feature') . ' ' . translate('messages.Configure Social Media Setup') . ' ' . translate('messages.Here.') }}">
                                                    <i class="tio-info text-muted"></i>
                                                </span>
                                                <a href="{{ route('admin.business-settings.third-party.social-login.view') }}" target="_blank" class="text-primary" data-toggle="tooltip" data-placement="top"
                                                   data-original-title="{{ translate('messages.Configure Social Media Setup') }}"><i class="tio-launch"></i></a>
                                            </span>
                                        </span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="tps-group mt-4 social-media-login-container" id="social-login-area" style="display: {{ (isset($data['social_login_status']) && $data['social_login_status'] == '1') ? '' : 'none' }}">
                            <h3 class="tps-group__label">{{ translate('Social Media Login Setup') }}</h3>
                            <div class="tps-note tps-note--warn mb-3">
                                <i class="tio-info"></i>
                                <div>
                                    <p>{{ translate('messages.At least one social media must remain active for login. Otherwise social media login can\'t work.') }}</p>
                                </div>
                            </div>
                            <div class="row g-3">
                                @foreach ([
                                    ['key' => 'google_login_status', 'name' => 'Google', 'active' => $google_login_status, 'off' => translate('messages.Google is currently disabled in the third-party social login configuration.')],
                                    ['key' => 'facebook_login_status', 'name' => 'Facebook', 'active' => $facebook_login_status, 'off' => translate('messages.Facebook is currently disabled in the third-party social login configuration.')],
                                    ['key' => 'apple_login_status', 'name' => 'Apple', 'active' => $apple_login_status, 'off' => translate('messages.Apple is currently disabled in the third-party social login configuration.')],
                                ] as $social)
                                    <div class="col-lg-4 col-sm-6">
                                        <div class="h-100" @if (!$social['active']) data-toggle="tooltip" title="{{ $social['off'] }}" @endif>
                                            <label class="tps-choice tps-choice--check">
                                                <input type="checkbox" class="social-media-status-checkbox" name="{{ $social['key'] }}" id="{{ $social['key'] }}" value="1" {{ (isset($data[$social['key']]) && $data[$social['key']] == '1') ? 'checked' : '' }} {{ !$social['active'] ? 'disabled' : '' }}>
                                                <span class="tps-choice__box">
                                                    <span class="tps-choice__mark"></span>
                                                    <span>
                                                        <span class="tps-choice__title">{{ $social['name'] }}</span>
                                                    </span>
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-checkmark-circle-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Verification') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('What customers must verify with a one-time code when they sign up.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="tps-note tps-note--warn mb-3">
                            <i class="tio-info"></i>
                            <div>
                                <p>{{ translate('At least one login option must remain active for verification. Otherwise you will be unable to select & save.') }}</p>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="h-100" @if (!$is_mail_active) data-toggle="tooltip" title="{{ translate('messages.Email verification is currently disabled from mail setup options.') }}" @endif>
                                    <label class="tps-choice tps-choice--check">
                                        <input type="checkbox" class="social-media-status-checkbox" name="email_verification_status" id="email_verification_status" value="1" {{ (isset($data['email_verification_status']) && $data['email_verification_status'] == '1') ? 'checked' : '' }} {{ !$is_mail_active ? 'disabled' : '' }}>
                                        <span class="tps-choice__box">
                                            <span class="tps-choice__mark"></span>
                                            <span>
                                                <span class="tps-choice__title d-flex align-items-center gap-1">
                                                    {{ translate('Email verification') }}
                                                    <a href="{{ route('admin.business-settings.third-party.mail-config') }}" target="_blank" class="text-primary" data-toggle="tooltip" data-placement="top"
                                                       data-original-title="{{ translate('messages.Email Setup') }}"><i class="tio-launch"></i></a>
                                                </span>
                                            </span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <label class="tps-choice tps-choice--check">
                                    <input type="checkbox" class="social-media-status-checkbox" name="phone_verification_status" id="phone_verification" value="1" {{ (isset($data['phone_verification_status']) && $data['phone_verification_status'] == '1') ? 'checked' : '' }}>
                                    <span class="tps-choice__box">
                                        <span class="tps-choice__mark"></span>
                                        <span>
                                            <span class="tps-choice__title">{{ translate('messages.Phone Number Verification') }}</span>
                                        </span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 otp-login-container">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-message-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('How to Get OTP for Login & Verification') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('The service that sends one-time codes for login and verification.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <div class="tps-note tps-note--warn mb-3">
                            <i class="tio-info"></i>
                            <div>
                                <p>{{ translate('messages.At least one login option must remain active for the OTP system to work.') }}</p>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="h-100" @if (!$is_firebase_active) data-toggle="tooltip" title="{{ translate('messages.Firebase OTP is currently disabled from OTP setup options.') }}" @endif>
                                    <label class="tps-choice">
                                        <input type="radio" value="firebase" name="send_otp_via" id="otp_firebase" {{ data_get($data, 'send_otp_via') == 'firebase' && $is_firebase_active ? 'checked' : '' }} {{ !$is_firebase_active ? 'disabled' : '' }}>
                                        <span class="tps-choice__box">
                                            <span class="tps-choice__mark"></span>
                                            <span>
                                                <span class="tps-choice__title">{{ translate('messages.Firebase OTP') }}</span>
                                                <span class="tps-choice__desc">
                                                    {{ translate('messages.With Firebase OTP enabled, verification codes will be sent through Firebase. To setup Firebase visit') }}
                                                    <a href="{{ route('admin.business-settings.third-party.firebase_otp_index') }}" target="_blank" class="text-primary text-underline font-weight-bold">{{ translate('messages.Firebase OTP Setup') }}</a>
                                                </span>
                                            </span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="h-100" @if (!$is_sms_active) data-toggle="tooltip" title="{{ translate('messages.SMS Gateway is currently disabled from OTP setup options.') }}" @endif>
                                    <label class="tps-choice">
                                        <input type="radio" value="sms" name="send_otp_via" id="otp_sms" {{ (data_get($data, 'send_otp_via') != 'firebase' || !$is_firebase_active) && $is_sms_active ? 'checked' : '' }} {{ !$is_sms_active ? 'disabled' : '' }}>
                                        <span class="tps-choice__box">
                                            <span class="tps-choice__mark"></span>
                                            <span>
                                                <span class="tps-choice__title">{{ translate('messages.Use SMS Gateway') }}</span>
                                                <span class="tps-choice__desc">
                                                    {{ translate('messages.With SMS Gateway you must setup at least one gateway. To setup visit') }}
                                                    <a href="{{ route('admin.business-settings.third-party.sms-module') }}" target="_blank" class="text-primary text-underline font-weight-bold">{{ translate('messages.Third-party SMS gateway') }}</a>
                                                </span>
                                            </span>
                                        </span>
                                    </label>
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
                        <button type="{{ getEnvMode() != 'demo' ? 'submit' : 'button' }}" class="btn btn--primary min-w-120px call-demo"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div class="modal fade" id="select-one-method-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog status-warning-modal text-center">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pb-0"><b></b>
                    <div class="text-center mb-20">
                        <img src="{{asset('public/assets/admin/img/modal/package-status-disable.png')}}" alt="" class="mb-20">
                        <h5 class="modal-title">{{translate('Important Alert!')}}</h5>
                    </div>
                    <p>{{ translate('At least one login method must stay active, or customers cannot log in.') }}</p>
                </div>
                <div class="modal-footer justify-content-center border-0">
                    <a type="button" class="btn btn--primary mw-300px" data-dismiss="modal"><i class="tio-checkmark-circle-outlined"></i> {{translate('Okay')}}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="sms-config-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog status-warning-modal text-center">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pb-0"><b></b>
                    <div class="text-center mb-20">
                        <img src="{{asset('public/assets/admin/img/sms-configuration.svg')}}" alt="" class="mb-20 img--80">
                        <h5 class="modal-title">{{translate('Set Up SMS Configuration First')}}</h5>
                    </div>
                    <p>{{ translate('Set up the SMS configuration first to enable the OTP system.') }}</p>
                </div>
                <div class="modal-footer justify-content-center border-0">
                    <a type="button" class="btn btn--primary w-100 mw-300px" href="{{ route('admin.business-settings.third-party.sms-module') }}" target="_blank"><i class="tio-settings-outlined"></i> {{translate('Go to SMS Configuration')}}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="select-one-method-android-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog status-warning-modal text-center">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pb-0"><b></b>
                    <div class="text-center mb-20">
                        <img src="{{asset('public/assets/admin/img/modal/package-status-disable.png')}}" alt="" class="mb-20">
                        <h5 class="modal-title">{{translate('Important Alert!')}}</h5>
                    </div>
                    <p>{{ translate('With social login only, enable at least Google or Facebook for Android users.') }}</p>
                </div>
                <div class="modal-footer justify-content-center border-0">
                    <a type="button" class="btn btn--primary mw-300px" data-dismiss="modal"><i class="tio-checkmark-circle-outlined"></i> {{translate('Okay')}}</a>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="select-one-method-social-login-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog status-warning-modal text-center">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pb-0"><b></b>
                    <div class="text-center mb-20">
                        <img src="{{asset('public/assets/admin/img/modal/package-status-disable.png')}}" alt="" class="mb-20">
                        <h5 class="modal-title">{{translate('Important Alert!')}}</h5>
                    </div>
                    <p>{{ translate('With social login, enable at least one of Google, Facebook or Apple.') }}</p>
                </div>
                <div class="modal-footer justify-content-center border-0">
                    <a type="button" class="btn btn--primary mw-300px" data-dismiss="modal"><i class="tio-checkmark-circle-outlined"></i> {{translate('Okay')}}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="setup-google-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog status-warning-modal text-center">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pb-0"><b></b>
                    <div class="text-center mb-20">
                        <img src="{{asset('public/assets/admin/img/modal/google.png')}}" alt="" class="mb-20">
                        <h5 class="modal-title">{{translate('Set Up Google Configuration First')}}</h5>
                    </div>
                    <p>{{ translate('Set up the Google configuration first to enable Google Login.') }}</p>
                </div>
                <div class="modal-footer justify-content-center border-0">
                    <a type="button" class="btn btn--primary mw-300px" href="{{route('admin.business-settings.third-party.social-login.view')}}" target="_blank"><i class="tio-settings-outlined"></i> {{translate('Go to Google Configuration')}}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="setup-facebook-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog status-warning-modal text-center">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pb-0"><b></b>
                    <div class="text-center mb-20">
                        <img src="{{asset('public/assets/admin/img/modal/facebook.png')}}" alt="" class="mb-20">
                        <h5 class="modal-title">{{translate('Set Up Facebook Configuration First')}}</h5>
                    </div>
                    <p>{{ translate('Set up the Facebook configuration first to enable Facebook Login.') }}</p>
                </div>
                <div class="modal-footer justify-content-center border-0">
                    <a type="button" class="btn btn--primary mw-300px" href="{{route('admin.business-settings.third-party.social-login.view')}}" target="_blank"><i class="tio-settings-outlined"></i> {{translate('Go to Facebook Configuration')}}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="setup-apple-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog status-warning-modal text-center">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pb-0"><b></b>
                    <div class="text-center mb-20">
                        <img src="{{asset('public/assets/admin/img/modal/apple.png')}}" alt="" class="mb-20">
                        <h5 class="modal-title">{{translate('Set Up Apple Configuration First')}}</h5>
                    </div>
                    <p>{{ translate('Set up the Apple configuration first to enable Apple Login.') }}</p>
                </div>
                <div class="modal-footer justify-content-center border-0">
                    <a type="button" class="btn btn--primary mw-300px" href="{{route('admin.business-settings.third-party.social-login.view')}}" target="_blank"><i class="tio-settings-outlined"></i> {{translate('Go to Apple Configuration')}}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="sms-config-verification-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog status-warning-modal text-center">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pb-0"><b></b>
                    <div class="text-center mb-20">
                        <img src="{{asset('public/assets/admin/img/sms-configuration.svg')}}" alt="" class="mb-20 img--80">
                        <h5 class="modal-title">{{translate('Set Up SMS Configuration First')}}</h5>
                    </div>
                    <p>{{ translate('Set up the SMS configuration first to enable phone verification.') }}</p>
                </div>
                <div class="modal-footer justify-content-center border-0">
                    <a type="button" class="btn btn--primary w-100 mw-300px" href="{{ route('admin.business-settings.third-party.sms-module') }}" target="_blank"><i class="tio-settings-outlined"></i> {{translate('Go to SMS Configuration')}}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="mail-config-verification-modal" data-backdrop="static" data-keyboard="false" tabindex="-1" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog status-warning-modal text-center">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pb-0"><b></b>
                    <div class="text-center mb-20">
                        <img src="{{asset('public/assets/admin/img/sms-configuration.svg')}}" alt="" class="mb-20 img--80">
                        <h5 class="modal-title">{{translate('Set Up Mail Configuration First')}}</h5>
                    </div>
                    <p>{{ translate('Set up the mail configuration first to enable email verification.') }}</p>
                </div>
                <div class="modal-footer justify-content-center border-0">
                    <a type="button" class="btn btn--primary w-100 mw-300px" href="{{ route('admin.business-settings.third-party.mail-config') }}" target="_blank"><i class="tio-settings-outlined"></i> {{translate('Go to Mail Configuration')}}</a>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script_2')
    <script type="text/javascript">
        $(document).ready(function() {
            $('[data-toggle="tooltip"]').tooltip();

            @if (session('select-one-method'))
            $('#select-one-method-modal').modal('show');
            @endif
            @if (session('sms-config'))
            $('#sms-config-modal').modal('show');
            @endif
            @if (session('select-one-method-android'))
            $('#select-one-method-android-modal').modal('show');
            @endif
            @if (session('select-one-method-social-login'))
            $('#select-one-method-social-login-modal').modal('show');
            @endif
            @if (session('setup-google'))
            $('#setup-google-modal').modal('show');
            @endif
            @if (session('setup-facebook'))
            $('#setup-facebook-modal').modal('show');
            @endif
            @if (session('setup-apple'))
            $('#setup-apple-modal').modal('show');
            @endif
            @if (session('sms-config-verification'))
            $('#sms-config-verification-modal').modal('show');
            @endif
            @if (session('mail-config-verification'))
            $('#mail-config-verification-modal').modal('show');
            @endif


            function toggleLoginSections() {
                const otpOrPhoneEnabled = $('#customer-otp-login').is(':checked') || $('#phone_verification').is(':checked');
                $('.otp-login-container').toggle(otpOrPhoneEnabled);
                $('#social-login-area').toggle($('#customer-social-login').is(':checked'));
            }

            function syncPhoneVerificationRequirement() {
                const otpLoginEnabled = $('#customer-otp-login').is(':checked');
                $('#phone_verification').prop('required', otpLoginEnabled);
                if (otpLoginEnabled) {
                    $('#phone_verification').prop('checked', true);
                }
            }

            toggleLoginSections();
            syncPhoneVerificationRequirement();

            $('.login-option-type').on('change', function() {
                toggleLoginSections();
                syncPhoneVerificationRequirement();
            });

            $('#phone_verification').on('click', function(e) {
                if ($('#customer-otp-login').is(':checked')) {
                    e.preventDefault();
                    $(this).prop('checked', true);
                    toastr.info('{{ translate('messages.Phone verification is required when OTP login is enabled.') }}');
                }
            });

            $('#phone_verification').on('change', function() {
                toggleLoginSections();
            });

            $('#login-settings-form').on('reset', function() {
                setTimeout(function() {
                    toggleLoginSections();
                    syncPhoneVerificationRequirement();
                }, 0);
            });

            $('#login-settings-form').on('submit', function(event) {
                if ($('#customer-otp-login').is(':checked') && !$('#phone_verification').is(':checked')) {
                    event.preventDefault();
                    toastr.error('{{ translate('messages.Phone verification is required when OTP login is enabled.') }}');
                }
            });

        });
    </script>
@endpush
