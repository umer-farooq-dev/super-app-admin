@extends('layouts.admin.app')

@section('title', translate('Test AI'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('3rd_party')
    active
@endsection

@section('content')
    <div class="content container-fluid tps">
        <div class="tps-head">
            <div class="tps-head__title">
                <span class="tps-head__icon"><i class="tio-robot"></i></span>
                <span class="tps-head__text">
                    <h1>{{ translate('AI configuration') }}</h1>
                </span>
            </div>
        </div>

        @include('admin-views.business-settings.partials.ai-tabs', ['current' => 'test'])

        <div class="py-2"></div>

        <div class="row g-3">
            <div class="col-lg-7">
                <form action="{{ route('admin.business-settings.openAITestRun') }}" method="post" data-ajax-form>
                    @csrf
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-checkmark-circle-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Test AI') }}</h2>
                                <p class="tps-card__subtitle">
                                    {{ translate('The saved key is checked with OpenAI, then asked for a one-word reply from the model the AI features use. That reply costs a tiny fraction of a cent.') }}
                                </p>
                            </div>
                            <div class="tps-card__aside">
                                <button type="submit" class="btn btn--primary btn-sm" @if (! $has_key || $is_demo) disabled @endif>
                                    <i class="tio-play-outlined"></i> {{ translate('Run test') }}
                                </button>
                            </div>
                        </div>

                        <div class="tps-card__body">
                            @unless ($has_key)
                                <div class="tps-note tps-note--warn mb-4 align-items-center">
                                    <i class="tio-warning"></i>
                                    <div class="flex-grow-1">{{ translate('Save an OpenAI API key before testing it.') }}</div>
                                    <a href="{{ route('admin.business-settings.openAI') }}" class="btn btn-outline-primary btn-sm flex-shrink-0">
                                        <i class="tio-settings"></i> {{ translate('AI configuration') }}
                                    </a>
                                </div>
                            @endunless

                            @include('admin-views.business-settings.3rd_party.partials._open-ai-test-results', ['results' => null, 'model' => $model])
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
                            <li>{{ translate('The test runs even while AI is switched off, so you can check the key before turning it on.') }}</li>
                            <li>{{ translate('Generating from an image also sends that image to OpenAI. Try it once on an item form to confirm.') }}</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
