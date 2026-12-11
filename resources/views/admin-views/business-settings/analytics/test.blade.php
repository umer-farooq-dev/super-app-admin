@extends('layouts.admin.app')

@section('title', translate('Test marketing tools'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('analytics_Script')
    active
@endsection

@section('content')
    <div class="content container-fluid tps">
        <div class="tps-head">
            <div class="tps-head__title">
                <span class="tps-head__icon"><i class="tio-chart-bar-4"></i></span>
                <span class="tps-head__text">
                    <h1>{{ translate('Marketing Tools') }}</h1>
                </span>
            </div>
        </div>

        @include('admin-views.business-settings.partials.test-tabs', [
            'label' => translate('Marketing tool sections'),
            'tabs' => [
                ['route' => 'admin.business-settings.marketing.analytic', 'label' => translate('Marketing tool config'), 'current' => false],
                ['route' => 'admin.business-settings.marketing.analyticTest', 'label' => translate('Test marketing tools'), 'current' => true],
            ],
        ])

        <div class="py-2"></div>

        <div class="row g-3">
            <div class="col-lg-7">
                <form action="{{ route('admin.business-settings.marketing.analyticTestRun') }}" method="post" data-ajax-form>
                    @csrf
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-checkmark-circle-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Test marketing tools') }}</h2>
                                <p class="tps-card__subtitle">
                                    {{ translate('Each saved ID is checked for the right format, Google IDs are looked up with Google, and each tool is checked for whether it is sent to the website.') }}
                                </p>
                            </div>
                            <div class="tps-card__aside">
                                <button type="submit" class="btn btn--primary btn-sm" @if ($is_demo) disabled @endif>
                                    <i class="tio-play-outlined"></i> {{ translate('Run test') }}
                                </button>
                            </div>
                        </div>

                        <div class="tps-card__body">
                            @include('admin-views.business-settings.analytics.partials._test-results', ['results' => []])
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
                            <li>{{ translate('Meta, LinkedIn, Pinterest, Snapchat, TikTok and X have no public way to look up an ID, so only its format is checked.') }}</li>
                            <li>{{ translate('The website loads these tools itself. Use each platform\'s tag assistant or event tester on the live website to confirm events arrive.') }}</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
