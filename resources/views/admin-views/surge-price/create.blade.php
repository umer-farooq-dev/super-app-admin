@extends('layouts.admin.app')

@section('title', translate('Create new surge price'))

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
                <i class="tio-trending-up"></i>
                <span>
                    {{ translate('Create new surge price') }}
                </span>
            </h1>
        </div>

        <form action="{{ route('admin.business-settings.zone.surge-price.store') }}" method="post" id="surge_form" class="row g-3">
            @csrf
            @include('admin-views.surge-price.partials._form')
        </form>
    </div>

    @include('admin-views.surge-price.partials._duration-modals')
@endsection

@push('script_2')
    <script type="text/javascript" src="{{ asset('public/assets/admin/js/moment.min.js') }}"></script>
    <script type="text/javascript" src="{{ asset('public/assets/admin/js/daterangepicker.min.js') }}"></script>
    @include('admin-views.surge-price.partials._duration-scripts')
@endpush
