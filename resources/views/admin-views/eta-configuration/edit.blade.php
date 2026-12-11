@extends('layouts.admin.app')

@section('title', translate('Update ETA configuration'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/surge-price.css') }}?v={{ @filemtime(public_path('assets/admin/css/surge-price.css')) }}">
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/delivery-rule.css') }}?v={{ @filemtime(public_path('assets/admin/css/delivery-rule.css')) }}">
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/eta-configuration.css') }}?v={{ @filemtime(public_path('assets/admin/css/eta-configuration.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <i class="tio-time"></i>
                <span>
                    {{ translate('Update ETA configuration') }}
                </span>
            </h1>
        </div>

        <form action="{{ route('admin.business-settings.zone.eta-configuration.update', [$configuration->id]) }}"
            method="post" id="eta-configuration-form" class="row g-3">
            @csrf
            @include('admin-views.eta-configuration.partials._form')
        </form>
    </div>
@endsection

@push('script_2')
    @include('admin-views.partials._module-removal-warning', [
        'formId' => 'eta-configuration-form',
        'soloModules' => $soloModules ?? [],
        'zoneName' => $zoneName ?? '',
        'warningTitle' => translate('messages.These Modules Will Be Unavailable'),
        'warningBody' => translate('messages.The modules below will be unavailable in this zone — this is the only ETA configuration covering them, and a module with no ETA configuration cannot be served.'),
    ])
    @include('admin-views.eta-configuration.partials._form-scripts')
@endpush
