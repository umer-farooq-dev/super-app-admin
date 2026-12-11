@extends('layouts.admin.app')

@section('title',\App\CentralLogics\Helpers::get_business_settings('business_name', false)??translate('Dashboard'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @include('admin-views.partials._module-dashboard')
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/apex-charts/apexcharts.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/view-pages/module-dashboard.js') }}"></script>
@endpush
