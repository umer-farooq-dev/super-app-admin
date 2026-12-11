@extends('layouts.admin.app')

@section('title',translate('SEO setup'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-form.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/item-form.css')) }}">
@endpush

@section('content')
<div class="content container-fluid tps itf">
    <div class="page-header">
        <h1 class="page-header-title text-break">
            <span class="page-header-icon">
                <img src="{{ asset('public/assets/admin/img/outline/seo-setting.svg') }}" alt="">
            </span>
            <span>{{ translate('Manage page SEO') }}</span>
        </h1>
    </div>

    <form id="page-meta-data-form" action="{{ route('admin.business-settings.seo-settings.pageMetaDataUpdate') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="page_name" value="{{ request()->page_name }}">
        @include('admin-views.business-settings.landing-page-settings.partial._meta_data', ['submit' => false])
        <div class="tps-actions--sticky mt-3">
            <div class="tps-card">
                <div class="tps-card__foot">
                    <button type="reset" id="reset_btn" form="page-meta-data-form" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                    <button type="submit" form="page-meta-data-form" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
