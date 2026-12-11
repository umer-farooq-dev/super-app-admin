@extends('layouts.admin.app')

@section('title', translate('Edit vendor'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/admin-shared.css') }}?v={{ @filemtime(public_path('assets/admin/css/admin-shared.css')) }}">
@endpush

@section('content')
    {{-- ?approve=1 comes from the request drawer's "Edit & Approve": the save also approves. --}}
    @php($approving = request()->boolean('approve') && ! $vendor->isApproved())
    <div class="content container-fluid vendor-form-page">
        <div class="page-header">
            <h1 class="page-header-title">
                <i class="tio-edit"></i>
                <span>{{ $approving ? translate('Edit & approve vendor') : translate('Edit vendor') }}</span>
            </h1>
            <p class="page-header-desc">{{ translate('The vendor\'s account and sign-in. Changes here apply to every store they own.') }}</p>
        </div>

        <form class="validate-form" action="{{ route('admin.users.vendor.update', $vendor->id) }}" method="post" autocomplete="off">
            @csrf
            @if($approving)
                <input type="hidden" name="approve" value="1">
            @endif
            @include('admin-views.vendor-management.partials._form')

            <div class="btn--container justify-content-end">
                <a href="{{ route('admin.users.vendor.view', $vendor->id) }}" class="btn btn--reset">{{ translate('messages.Cancel') }}</a>
                <button type="submit" class="btn btn--primary"><i class="tio-save"></i>
                    {{ $approving ? translate('Update & approve') : translate('Save information') }}
                </button>
            </div>
        </form>
    </div>
@endsection

@push('script_2')
    @include('admin-views.vendor-management.partials._map_scripts')
@endpush
