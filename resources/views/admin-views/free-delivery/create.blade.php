@extends('layouts.admin.app')

@section('title', translate('Add new free delivery'))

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
                <i class="tio-gift"></i>
                <span>
                    {{ translate('Add new free delivery') }}
                </span>
            </h1>
        </div>

        <form action="{{ route('admin.business-settings.zone.free-delivery.store') }}" method="post"
            id="free-delivery-form" class="row g-3">
            @csrf
            @include('admin-views.free-delivery.partials._form', ['setup' => null])
        </form>
    </div>
@endsection

@push('script_2')
    @include('admin-views.free-delivery.partials._form-scripts')
@endpush
