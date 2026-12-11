@extends('layouts.admin.app')

@section('title',translate('Admin landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/landing-meta-data.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/landing-meta-data.css')) }}">
@endpush

@section('content')
<div class="content container-fluid tps lmd">
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h1 class="page-header-title"> <span class="page-header-icon"><img src="{{asset('public/assets/admin/img/outline/landing.svg')}}" alt=""></span> <span>{{ translate('messages.Admin landing pages') }}</span> </h1>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
        </div>
    </div>
    <div class="js-nav-scroller hs-nav-scroller-horizontal mb-3">
        @include('admin-views.business-settings.landing-page-settings.top-menu-links.admin-landing-page-links')
    </div>

    @include('admin-views.business-settings.landing-page-settings.partial._landing_meta_form', [
        'action' => route('admin.business-settings.admin-landing-page-settings-update', 'meta-data'),
        'site_url' => url('/'),
    ])
</div>
    @include('admin-views.business-settings.landing-page-settings.partial.how-it-work')
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/landing-meta-data.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/landing-meta-data.js')) }}"></script>
@endpush
