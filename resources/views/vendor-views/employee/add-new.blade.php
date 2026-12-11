@extends('layouts.vendor.app')
@section('title', translate('Employee add'))
@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/employee-form.css') }}">
@endpush


@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/role.png') }}" alt="">
                </span>
                <span>{{ translate('messages.Add new employee') }}</span>
            </h1>
        </div>

        @include('vendor-views.employee._form', ['employee' => null, 'action' => route('vendor.employee.add-new')])
    </div>
@endsection

@push('script_2')
    @include('admin-views.business-settings.partials.third-party-scripts')
    <script src="{{ asset('public/assets/admin/js/view-pages/employee-form.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/employee-form.js')) }}"></script>
@endpush
