@extends('layouts.admin.app')

@section('title',$store->name."'s ".translate('Meta data'))

@php($openai_enabled = data_get(\App\CentralLogics\Helpers::get_business_settings('openai_config'), 'status') == 1)
@php($aiRoutePrefix = 'admin.rental.provider.vehicle.ai')
@php($aiRequestType = 'admin')

@push('css_or_js')
    <link href="{{asset('public/assets/admin/css/croppie.css')}}" rel="stylesheet">
    @if ($openai_enabled)
        <link rel="stylesheet" href="{{ asset('public/assets/admin/css/AI/animation/product/ai-sidebar.css') }}">
    @endif
@endpush

@section('content')
<div class="content container-fluid">
    @include('rental::admin.provider.details.partials._header',['store'=>$store])
    <div class="tab-content">
        <div class="tab-pane fade show active" id="vendor">
                <div class="card-body">
                    <form action="{{route('admin.store.update-meta-data',[$store['id']])}}" method="post"
                    enctype="multipart/form-data" class="col-12">
                    @csrf
                        {{-- Same card, Generate button and field rules as the vehicle SEO step. --}}
                        <div id="vehicle-meta-section">
                            @if ($openai_enabled)
                                @include('rental::admin.vehicle.partials._ai_generate_btn', ['section' => 'seo', 'error' => translate('messages.Add the provider name first')])
                                {{-- What the Generate button writes from; not submitted (no name attribute). --}}
                                <input type="hidden" id="default_name" value="{{ $store->getRawOriginal('name') }}">
                                <input type="hidden" id="default_description" value="{{ $store->getRawOriginal('address') }}">
                            @endif
                            @include('admin-views.business-settings.landing-page-settings.partial._meta_data',['submit' => true])
                        </div>
                    </form>
                </div>

        </div>
    </div>
</div>

@if ($openai_enabled)
    <input type="hidden" id="vehicle_ai_lang" value="{{ \App\CentralLogics\Helpers::system_default_language() }}">
    <input type="hidden" id="vehicle_ai_request_type" value="{{ $aiRequestType }}">
@endif
@endsection

@push('script_2')
<script src="{{asset('Modules/Rental/public/assets/js/admin/view-pages/provider-meta-data.js')}}"></script>
@if ($openai_enabled)
    <script src="{{ asset('Modules/Rental/public/assets/js/admin/view-pages/vehicle-ai.js') }}"></script>
@endif
@include('rental::shared._vehicle-wizard-meta-script', ['scope' => '#vehicle-meta-section'])
@endpush
