@extends('layouts.admin.app')

@section('title', translate('Send test SMS'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    @php
        $is_demo = getEnvMode() == 'demo' || env('APP_ENV') == 'demo';
        $addon_overrides = $published_status == 1;
        $values = $active_gateway?->live_values ?? [];

        $gateway_labels = [
            'twilio' => 'Twilio',
            'nexmo' => 'Vonage (Nexmo)',
            '2factor' => '2Factor',
            'msg91' => 'MSG91',
            'alphanet_sms' => 'AlphaNet SMS',
        ];

        $gateway_name = $active_gateway
            ? ($gateway_labels[$active_gateway->key_name] ?? ucfirst(str_replace('_', ' ', $active_gateway->key_name)))
            : null;

        $details = array_filter([
            translate('Sender') => $values['from'] ?? $values['sender_id'] ?? $values['messaging_service_sid'] ?? null,
            'Template ID' => $values['template_id'] ?? null,
            translate('Message template') => $values['otp_template'] ?? null,
        ]);
    @endphp

    <div class="content container-fluid tps">
        @include('admin-views.business-settings.partials.third-party-header', [
            'icon' => 'tio-message',
            'title' => translate('messages.Sms gateway setup'),
        ])

        @include('admin-views.business-settings.partials.sms-tabs', ['current' => 'test'])

        <div class="py-2"></div>

        <div class="row g-3">
            <div class="col-lg-7">
                <form action="{{ route('admin.business-settings.third-party.sms-test-send') }}" method="post"
                      data-ajax-form
                      data-ajax-confirm="{{ translate('A test SMS will be sent to this number through the active gateway.') }}"
                      data-ajax-confirm-title="{{ translate('messages.Are you sure?') }}"
                      data-ajax-confirm-yes="{{ translate('Send SMS') }}"
                      data-ajax-confirm-no="{{ translate('messages.No') }}">
                    @csrf
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-telegram"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Send test SMS') }}</h2>
                                <p class="tps-card__subtitle">
                                    {{ translate('A one-time code is sent the same way users receive their OTP.') }}
                                </p>
                            </div>
                            <div class="tps-card__aside">
                                <span class="tps-pill {{ $active_gateway || $addon_overrides ? 'tps-pill--on' : 'tps-pill--off' }}">
                                    {{ $active_gateway || $addon_overrides ? translate('messages.Active') : translate('messages.Inactive') }}
                                </span>
                            </div>
                        </div>

                        <div class="tps-card__body">
                            @if ($addon_overrides)
                                <div class="tps-note tps-note--info mb-4">
                                    <i class="tio-info"></i>
                                    <div>{{ translate('The SMS gateway add-on is on, so the test SMS goes through its active gateway.') }}</div>
                                </div>
                            @elseif (! $active_gateway)
                                <div class="tps-note tps-note--warn mb-4 align-items-center">
                                    <i class="tio-warning"></i>
                                    <div class="flex-grow-1">{{ translate('No SMS gateway is active, so no test SMS will be delivered.') }}</div>
                                    <a href="{{ route('admin.business-settings.third-party.sms-module') }}" class="btn btn-outline-primary btn-sm flex-shrink-0">
                                        <i class="tio-settings"></i> {{ translate('SMS config') }}
                                    </a>
                                </div>
                            @endif

                            <div class="row gx-3 gy-2 align-items-end">
                                <div class="col-md-8 col-sm-7">
                                    <div class="tps-field">
                                        <label for="test-phone" class="tps-field__label">{{ translate('Phone') }}</label>
                                        <input type="tel" id="test-phone" name="phone" class="form-control"
                                               autocomplete="off" required>
                                    </div>
                                </div>
                                <div class="col-md-4 col-sm-5">
                                    <button type="submit" class="btn btn--primary h--45px btn-block">
                                        <i class="tio-telegram"></i> {{ translate('Send SMS') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <div class="col-lg-5">
                <div class="tps-card">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-info-outined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Current configuration') }}</h2>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        @if ($active_gateway)
                            <ul class="list-unstyled m-0 d-flex flex-column __gap-12px fs-12">
                                <li class="d-flex align-items-center justify-content-between gap-2">
                                    <span class="text-muted">{{ translate('Gateway') }}</span>
                                    <span class="font-weight-bold text-right">{{ $gateway_name }}</span>
                                </li>
                                @foreach ($details as $label => $value)
                                    <li class="d-flex align-items-center justify-content-between gap-2">
                                        <span class="text-muted">{{ $label }}</span>
                                        <span class="font-weight-bold text-right">{{ $is_demo ? '—' : $value }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="text-muted fs-12 m-0">{{ translate('No SMS gateway is active.') }}</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
