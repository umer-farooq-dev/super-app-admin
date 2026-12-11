@extends('layouts.admin.app')

@section('title', translate('Test reCAPTCHA'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    @php
        $is_ready = $site_key !== '' && $has_secret_key && ! $is_demo;
        $client_strings = [
            'not_loaded' => translate('The reCAPTCHA script could not be loaded.'),
        ];
    @endphp

    <div class="content container-fluid tps">
        @include('admin-views.business-settings.partials.third-party-header', [
            'icon' => 'tio-robot',
            'title' => translate('messages.reCaptcha credentials setup'),
        ])

        @include('admin-views.business-settings.partials.recaptcha-tabs', ['current' => 'test'])

        <div class="py-2"></div>

        <div class="row g-3">
            <div class="col-lg-7">
                <form action="{{ route('admin.business-settings.third-party.recaptcha_test_run') }}" method="post"
                      id="recaptcha-test-form" data-strings="{{ json_encode($client_strings) }}"
                      data-site-key="{{ $is_ready ? $site_key : '' }}">
                    @csrf
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-checkmark-circle-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Test reCAPTCHA') }}</h2>
                                <p class="tps-card__subtitle">
                                    {{ translate('This browser gets a token with the site key, and the server checks it with the secret key, the same way a login form does.') }}
                                </p>
                            </div>
                            <div class="tps-card__aside">
                                <button type="submit" class="btn btn--primary btn-sm" id="recaptcha-test-run" @unless ($is_ready) disabled @endunless>
                                    <i class="tio-play-outlined"></i> {{ translate('Run test') }}
                                </button>
                            </div>
                        </div>

                        <div class="tps-card__body">
                            @if ($site_key === '' || ! $has_secret_key)
                                <div class="tps-note tps-note--warn mb-4 align-items-center">
                                    <i class="tio-warning"></i>
                                    <div class="flex-grow-1">{{ translate('Save both reCAPTCHA keys before testing them.') }}</div>
                                    <a href="{{ route('admin.business-settings.third-party.recaptcha_index') }}" class="btn btn-outline-primary btn-sm flex-shrink-0">
                                        <i class="tio-settings"></i> {{ translate('reCAPTCHA config') }}
                                    </a>
                                </div>
                            @endif

                            @include('admin-views.business-settings.partials._recaptcha-test-results', ['results' => null, 'answer' => null])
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
                            <li>{{ translate('Only this domain is tested. Each other domain that shows a captcha must be added in the reCAPTCHA admin console.') }}</li>
                            <li>{{ translate('The test runs even while reCAPTCHA is switched off, so you can check the keys before turning it on.') }}</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script_2')
    @if ($is_ready)
        <script src="https://www.google.com/recaptcha/api.js?render={{ urlencode($site_key) }}" async defer></script>
        <script>
            "use strict";

            (function () {
                const form = document.getElementById('recaptcha-test-form');
                const button = document.getElementById('recaptcha-test-run');
                const siteKey = form.dataset.siteKey;
                const strings = JSON.parse(form.dataset.strings);
                const label = button.innerHTML;
                const working = (window.appAjaxLang && window.appAjaxLang.working) || 'Working...';

                function busy(on) {
                    button.disabled = on;
                    button.innerHTML = on
                        ? '<span class="spinner-border spinner-border-sm mr-1" role="status" aria-hidden="true"></span>' + working
                        : label;
                }

                function send(token, clientError) {
                    busy(false);
                    AppAjax.submit(form, {data: {token: token || '', client_error: clientError || ''}});
                }

                function whenReady(callback, waited) {
                    if (window.grecaptcha && grecaptcha.ready) {
                        grecaptcha.ready(callback);
                        return;
                    }
                    if ((waited || 0) >= 10000) {
                        send('', strings.not_loaded);
                        return;
                    }
                    setTimeout(function () {
                        whenReady(callback, (waited || 0) + 250);
                    }, 250);
                }

                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    if (button.disabled) {
                        return;
                    }
                    busy(true);
                    whenReady(function () {
                        try {
                            grecaptcha.execute(siteKey, {action: 'admin_test'}).then(function (token) {
                                send(token);
                            }, function (error) {
                                send('', String(error && (error.message || error)));
                            });
                        } catch (error) {
                            send('', String(error && (error.message || error)));
                        }
                    });
                });
            })();
        </script>
    @endif
@endpush
