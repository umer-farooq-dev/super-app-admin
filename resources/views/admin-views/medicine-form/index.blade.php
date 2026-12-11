@extends('layouts.admin.app')

@section('title', translate('Medicine Form'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/condition.svg') }}" alt="">
                </span>
                <span>{{ translate('Medicine Form Setup') }}</span>
            </h1>
        </div>

        <div class="row g-3">
            <div class="col-12 tps">
                <div class="tps-card">
                    <form action="{{ route('admin.medicine-form.store') }}" method="post" class="custom-validation"
                        id="medicine-form-add-form"
                        data-ajax-form
                        data-ajax-refresh="[data-ajax-region]"
                        data-ajax-reset>
                        @csrf
                        <div class="tps-card__head">
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Add New Medicine Form') }}</h2>
                            </div>
                        </div>

                        <div class="tps-card__body">
                            <div class="tps-drawer__panel">
                                @include('admin-views.medicine-form.partials._form-fields', [
                                    'medicineForm' => null,
                                    'translated' => [],
                                    'suffix' => '',
                                ])
                            </div>
                        </div>

                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-checkmark-circle-outlined"></i> {{ translate('messages.Save') }}</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-12">
                @include('admin-views.medicine-form.partials._list')
            </div>
        </div>
    </div>

    <div id="offcanvas__medicine_form" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div id="medicine-form-drawer" class="h-100"></div>
    </div>
    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

    @include('admin-views.medicine-form.partials._delete-modal')
@endsection

@push('script_2')
    @include('admin-views.medicine-form.partials._scripts')
@endpush
