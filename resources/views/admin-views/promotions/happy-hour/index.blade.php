@extends('layouts.admin.app')

@section('title',translate('Create happy hour'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}" rel="stylesheet">
    @include('admin-views.promotions.happy-hour.partials._schedule_styles')
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon"><i class="tio-time"></i></span>
                <span>{{translate('Create happy hour')}}</span>
            </h1>
        </div>

        <form action="{{route('admin.happy-hour.store')}}" method="post" enctype="multipart/form-data" id="happy-hour-form">
            @csrf
            <div class="row g-3">
                @include('admin-views.promotions.happy-hour.partials._form_body', ['happyHour' => null])

                <div class="col-12 tps-actions--sticky">
                    <div class="tps-card">
                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
                            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @include('admin-views.promotions.happy-hour.partials._schedule_modals')
@endsection

@push('script_2')
    <script>
        const initialState = {};
        const formUrl = '{{ route('admin.happy-hour.store') }}';
        const redirectUrl = '{{ route('admin.happy-hour.list') }}';
        const successMessage = '{{ translate('Added successfully') }}';
    </script>
    @include('admin-views.promotions.happy-hour.partials._schedule_scripts')
    @include('admin-views.promotions.happy-hour.partials._overlap_alert')
    @include('admin-views.promotions.happy-hour.partials._form_scripts')
@endpush
