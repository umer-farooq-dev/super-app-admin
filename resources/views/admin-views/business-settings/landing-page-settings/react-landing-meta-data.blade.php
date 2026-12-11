@extends('layouts.admin.app')

@section('title',translate('React landing page'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/landing-meta-data.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/landing-meta-data.css')) }}">
@endpush

@section('content')
<div class="content container-fluid tps lmd">
    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h1 class="page-header-title">
                <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/outline/landing.svg') }}" alt=""></span>
                <span>{{ translate('React landing page') }}</span>
            </h1>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#how-it-works"><i class="tio-info-outined"></i> {{ translate('See how it works') }}</button>
        </div>
    </div>
    <div class="mb-3">
        <div class="js-nav-scroller tabs-slide-wrap position-relative hs-nav-scroller-horizontal">
            @include('admin-views.business-settings.landing-page-settings.top-menu-links.react-landing-page-links')
            <div class="arrow-area">
                <div class="button-prev align-items-center">
                    <button type="button"
                        class="btn btn-click-prev mr-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                        <i class="tio-chevron-left fs-24"></i>
                    </button>
                </div>
                <div class="button-next align-items-center">
                    <button type="button"
                        class="btn btn-click-next ml-auto border-0 btn-primary rounded-circle fs-12 p-2 d-center">
                        <i class="tio-chevron-right fs-24"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    @include('admin-views.business-settings.landing-page-settings.partial._landing_meta_form', [
        'action' => route('admin.business-settings.react-landing-page-settings-update', 'meta-data'),
    ])
</div>
@include('admin-views.business-settings.landing-page-settings.partial.how-it-work-react')
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/landing-meta-data.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/landing-meta-data.js')) }}"></script>
@endpush
