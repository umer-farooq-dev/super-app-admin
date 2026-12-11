@extends('layouts.admin.app')

@section('title', translate('Test Firebase OTP'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        @include('admin-views.business-settings.partials.third-party-header', [
            'icon' => 'tio-fingerprint',
            'title' => translate('Firebase OTP Verification'),
        ])

        @include('admin-views.business-settings.partials.test-tabs', [
            'label' => translate('Firebase OTP setup sections'),
            'tabs' => [
                ['route' => 'admin.business-settings.third-party.firebase_otp_index', 'label' => translate('Firebase OTP config'), 'current' => false],
                ['route' => 'admin.business-settings.third-party.firebase_otp_test', 'label' => translate('Test Firebase OTP'), 'current' => true],
            ],
        ])

        <div class="py-2"></div>

        <div class="row g-3">
            <div class="col-lg-7">
                <form action="{{ route('admin.business-settings.third-party.firebase_otp_test_run') }}" method="post" data-ajax-form>
                    @csrf
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-checkmark-circle-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Test Firebase OTP') }}</h2>
                                <p class="tps-card__subtitle">
                                    {{ translate('The web API key is checked with Firebase the way OTP login verifies a code. No SMS is sent.') }}
                                </p>
                            </div>
                            <div class="tps-card__aside">
                                <button type="submit" class="btn btn--primary btn-sm" @if (! $has_key || $is_demo) disabled @endif>
                                    <i class="tio-play-outlined"></i> {{ translate('Run test') }}
                                </button>
                            </div>
                        </div>

                        <div class="tps-card__body">
                            @if (! $has_key)
                                <div class="tps-note tps-note--warn mb-4 align-items-center">
                                    <i class="tio-warning"></i>
                                    <div class="flex-grow-1">{{ translate('Save the web API key before testing it.') }}</div>
                                    <a href="{{ route('admin.business-settings.third-party.firebase_otp_index') }}" class="btn btn-outline-primary btn-sm flex-shrink-0">
                                        <i class="tio-settings"></i> {{ translate('Firebase OTP config') }}
                                    </a>
                                </div>
                            @elseif (! $is_active)
                                <div class="tps-note tps-note--info mb-4">
                                    <i class="tio-info"></i>
                                    <div>{{ translate('Firebase OTP is switched off. The test still checks the saved key.') }}</div>
                                </div>
                            @endif

                            @include('admin-views.business-settings.partials._firebase-test-results', ['results' => null])
                        </div>
                    </div>
                </form>
            </div>

            <div class="col-lg-5">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-info-outined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('What this does not cover') }}</h2>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <ul class="tps-steps m-0">
                            <li>{{ translate('The apps send the OTP SMS through Firebase themselves, so test a real sign-in on a device.') }}</li>
                            <li>{{ translate('The website must be in the authorised domains list to send codes from the browser.') }}</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
