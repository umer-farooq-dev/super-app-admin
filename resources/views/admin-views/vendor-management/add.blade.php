@extends('layouts.admin.app')

@section('title', translate('Add new vendor'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid vendor-form-page">
        <div class="page-header">
            <h1 class="page-header-title">
                <i class="tio-user-add"></i>
                <span>{{ translate('Add new vendor') }}</span>
            </h1>
        </div>

        <form class="validate-form" action="{{ route('admin.users.vendor.store') }}" method="post"
              autocomplete="off" enctype="multipart/form-data">
            @csrf
            @include('admin-views.vendor-management.partials._form')

            <div class="btn--container justify-content-end">
                <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                <button type="submit" class="btn btn--primary"><i class="tio-save"></i> {{ translate('Save information') }}</button>
            </div>
        </form>
    </div>
@endsection

@push('script_2')
    @include('admin-views.vendor-management.partials._map_scripts')
@endpush
