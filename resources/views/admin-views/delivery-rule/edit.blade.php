@extends('layouts.admin.app')

@section('title', translate('messages.Update Delivery Rule'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/surge-price.css') }}?v={{ @filemtime(public_path('assets/admin/css/surge-price.css')) }}">
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/delivery-rule.css') }}?v={{ @filemtime(public_path('assets/admin/css/delivery-rule.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/condition.svg') }}" alt="">
                </span>
                <span>{{ translate('Delivery rule setup') }}</span>
            </h1>
        </div>

        <form action="{{ route("admin.business-settings.zone.delivery-rule.update", $rule->id) }}" method="post" id="delivery-rule-form" data-rule-id="{{ $rule->id }}">
            @csrf
            @include('admin-views.delivery-rule.partials._form', ['rule' => $rule])
        </form>
    </div>

    @include('admin-views.delivery-rule.partials._success-modal', ['isUpdate' => true])
@endsection

@push('script_2')
    @include('admin-views.partials._module-removal-warning', [
        'formId' => 'delivery-rule-form',
        'soloModules' => $soloModules ?? [],
        'zoneName' => $zoneName ?? '',
        'warningTitle' => translate('messages.These Modules Will Be Unavailable'),
        'warningBody' => translate('messages.The modules below will be unavailable in this zone — this is the only delivery charge setup covering them, and a module with no delivery charge setup cannot be served.'),
    ])
    @include('admin-views.delivery-rule.partials._form-scripts')
@endpush
