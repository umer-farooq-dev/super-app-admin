@extends('layouts.admin.app')

@section('title', translate('Test storage'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        @include('admin-views.business-settings.partials.third-party-header', [
            'icon' => 'tio-cloud',
            'title' => translate('messages.Storage connection credentials setup'),
        ])

        @include('admin-views.business-settings.partials.test-tabs', [
            'label' => translate('Storage setup sections'),
            'tabs' => [
                ['route' => 'admin.business-settings.third-party.storage_connection_index', 'label' => translate('Storage config'), 'current' => false],
                ['route' => 'admin.business-settings.third-party.storage_connection_test', 'label' => translate('Test storage'), 'current' => true],
            ],
        ])

        <div class="py-2"></div>

        <div class="row g-3">
            <div class="col-lg-7">
                <form action="{{ route('admin.business-settings.third-party.storage_connection_test_run') }}" method="post" data-ajax-form>
                    @csrf
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-checkmark-circle-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Test storage') }}</h2>
                                <p class="tps-card__subtitle">
                                    {{ translate('A small test file is written, read back and deleted, the same way uploads are stored.') }}
                                </p>
                            </div>
                            <div class="tps-card__aside">
                                <button type="submit" class="btn btn--primary btn-sm" @if ($is_demo) disabled @endif>
                                    <i class="tio-play-outlined"></i> {{ translate('Run test') }}
                                </button>
                            </div>
                        </div>

                        <div class="tps-card__body">
                            @include('admin-views.business-settings.partials._storage-test-results', ['results' => ['active' => $active]])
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
                            <li>{{ translate('S3 is tested with the saved credentials even when local storage is in use, so you can check them before switching.') }}</li>
                            <li>{{ translate('Files uploaded before a switch stay where they were stored.') }}</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
