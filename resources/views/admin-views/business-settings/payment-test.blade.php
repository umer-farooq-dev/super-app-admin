@extends('layouts.admin.app')

@section('title', translate('Test payment gateways'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        @include('admin-views.business-settings.partials._payment-method-head')

        <div class="row g-3">
            <div class="col-lg-7">
                <form action="{{ route('admin.business-settings.third-party.payment-method-test-run') }}" method="post" data-ajax-form>
                    @csrf
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-checkmark-circle-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Test payment gateways') }}</h2>
                                <p class="tps-card__subtitle">
                                    {{ translate('Each gateway with saved credentials is asked to authenticate in its current mode. No payment is created and no money moves.') }}
                                </p>
                            </div>
                            <div class="tps-card__aside">
                                <button type="submit" class="btn btn--primary btn-sm" @if ($is_demo || ! $gateways) disabled @endif>
                                    <i class="tio-play-outlined"></i> {{ translate('Run test') }}
                                </button>
                            </div>
                        </div>

                        <div class="tps-card__body">
                            @include('admin-views.business-settings.partials._payment-test-results', ['gateways' => $gateways])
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
                            <li>{{ translate('Callback and webhook URLs are only used during a real payment, so make one small test payment per gateway.') }}</li>
                            <li>{{ translate('Each gateway is tested in the mode it is saved in. Switch the mode and save to test the other one.') }}</li>
                            <li>{{ translate('If the payment gateway add-on is on, its own settings are used at checkout instead of these.') }}</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
