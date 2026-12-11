@extends('layouts.admin.app')

@section('title', translate('Update additional delivery charge'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/delivery-rule.css') }}?v={{ @filemtime(public_path('assets/admin/css/delivery-rule.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet"
        href="{{ asset('public/assets/admin/css/additional-delivery-charge.css') }}?v={{ @filemtime(public_path('assets/admin/css/additional-delivery-charge.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <i class="tio-money"></i>
                <span>
                    {{ translate('messages.Additional_Delivery_Charge') }}
                </span>
            </h1>
        </div>

        <form action="{{ route('admin.business-settings.zone.additional-delivery-charge.update', [$setup->id]) }}" method="post" id="additional-charge-form" class="row g-3">
            @csrf
            @include('admin-views.additional-delivery-charge.partials._form')

        </form>
    </div>
@endsection

@push('script_2')
    @include('admin-views.partials._module-removal-warning', [
        'formId' => 'additional-charge-form',
        'soloModules' => $soloModules ?? [],
        'zoneName' => $zoneName ?? '',
        'warningTitle' => translate('messages.Additional Delivery Charge Will Stop Applying'),
        'warningBody' => translate('messages.Additional Delivery Charge will no longer apply to the modules below in this zone. They stay available in the zone and are charged the normal delivery fee.'),
    ])
@endpush
@include('admin-views.additional-delivery-charge.partials._form-scripts')
