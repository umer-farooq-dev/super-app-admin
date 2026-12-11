@extends('layouts.admin.app')

@section('title',translate('Create BOGO offer'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}" rel="stylesheet">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon"><i class="tio-gift"></i></span>
                <span>{{translate('Create BOGO offer')}}</span>
            </h1>
        </div>

        <form action="{{route('admin.bogo-offer.store')}}" method="post" enctype="multipart/form-data" id="bogo-offer-form">
            @csrf
            <div class="row g-3">
                @include('admin-views.promotions.bogo-offer.partials._form_body', ['offer' => null])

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
@endsection

@push('script_2')
    <script>
        const formUrl = '{{ route('admin.bogo-offer.store') }}';
        const redirectUrl = '{{ route('admin.bogo-offer.list') }}';
        const successMessage = '{{ translate('Added successfully') }}';
    </script>
    @include('admin-views.promotions.bogo-offer.partials._form_scripts')
@endpush
