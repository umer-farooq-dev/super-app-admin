@extends('layouts.admin.app')

@section('title',translate('Edit cashback offer'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/cashback-form.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/cashback-form.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps cbk">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/outline/cashback.svg')}}" alt="">
                </span>
                <span>
                    {{translate('Edit cashback offer')}}
                </span>
            </h1>
        </div>

        <div class="row g-3">
            <div class="col-xl-8">
                <form action="{{ route('admin.users.cashback.update', ['id' => $cashback?->id]) }}" method="POST">
                    @csrf
                    @include('admin-views.promotions.cashback.partials._form', [
                        'submitLabel' => translate('Update'),
                        'submitIcon' => 'tio-save',
                    ])
                </form>
            </div>

            <div class="col-xl-4">
                @include('admin-views.promotions.cashback.partials._preview')
            </div>
        </div>
    </div>
@endsection

@push('script_2')
    @include('admin-views.promotions.cashback.partials._config', ['startsToday' => false])
@endpush
