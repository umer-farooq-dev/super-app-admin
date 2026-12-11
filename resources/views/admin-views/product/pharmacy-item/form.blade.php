@extends($page['layout'])

@section('title', $page['title'])

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/item-form.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/AI/animation/product/ai-sidebar.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/tags-input.min.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/pharmacy-item.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/pharmacy-item.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps itf">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/items.png') }}" alt="">
                </span>
                <span>{{ $page['title'] }}</span>
            </h1>
        </div>

        <form action="{{ $routes['action'] }}"
            method="post" enctype="multipart/form-data" id="pharmacy-item-form" class="validate-form"
            data-ajax-form data-ajax-follow-redirect
            data-categories-url="{{ $routes['categories'] }}"
            data-conditions-url="{{ $routes['conditions'] }}"
            data-module-id="{{ $moduleId }}"
            data-combination-url="{{ $routes['combination'] }}"
            data-variant-stock="{{ ($variantStock ?? false) ? 'true' : 'false' }}">
            @csrf
            <input type="hidden" id="request_type" value="{{ $page['requestType'] }}">
            <input type="hidden" id="module_type" value="pharmacy">
            @if ($page['requestType'] === 'vendor')
                {{-- The AI endpoints gate and charge a store's AI quota by this id, as on the vendor's
                     other add-item page. An admin creates a master medicine, which has no store. --}}
                <input type="hidden" id="store_id" value="{{ \App\Support\Vendor\StoreContext::id() }}">
            @endif
            <div class="row g-3">
                @include('admin-views.product.pharmacy-item.partials._form-basic')
                @include('admin-views.product.pharmacy-item.partials._form-general')
                @if ($storePricing ?? false)
                    @include('vendor-views.product.pharmacy-item.partials._form-store-pricing')
                @endif
                @include('admin-views.product.pharmacy-item.partials._form-alternatives')
                @include('admin-views.product.pharmacy-item.partials._form-media')

                @include('admin-views.product.pharmacy-item.partials._form-attributes')

                <div class="col-12">
                    @include('admin-views.business-settings.landing-page-settings.partial._meta_data', ['item' => $item])
                </div>

                {{-- The AI assistant (create a whole item from an image or a description), as on the
                     other modules' item forms. It shows its button only when AI is switched on. --}}
                @include('admin-views.product.partials._ai_sidebar', ['openai_config' => ['status' => $openaiEnabled ? 1 : 0]])

                <div class="col-12 tps-actions--sticky">
                    <div class="tps-card">
                        <div class="tps-card__foot">
                            <button type="reset" id="pharmacy-item-reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-checkmark-circle-outlined"></i> {{ $page['submit'] }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @include('admin-views.product.pharmacy-item.partials._alternative-drawer')
@endsection

@push('script_2')
    <script src="{{ asset('public/assets/admin/js/spartan-multi-image-picker.js') }}"></script>
    <script src="{{ asset('public/assets/admin/ckeditor/ckeditor.js') }}"></script>
    <script src="{{ asset('public/assets/admin/js/tags-input.min.js') }}"></script>
    @if ($openaiEnabled)
        {{-- Versioned by file time, like pharmacy-item-form.js below, so a change to these scripts
             reaches the browser instead of a cached copy. --}}
        @foreach (['product-title-autofill', 'product-description-autofill', 'general-setup-autofill', 'product-others-autofill', 'other-variation-setup-auto-fill', 'ai-sidebar', 'compressor/image-compressor', 'compressor/compressor.min'] as $aiScript)
            <script src="{{ asset('public/assets/admin/js/AI/products/'.$aiScript.'.js') }}?v={{ @filemtime(public_path('assets/admin/js/AI/products/'.$aiScript.'.js')) }}"></script>
        @endforeach
    @endif
    <script src="{{ asset('public/assets/admin/js/view-pages/pharmacy-item-form.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/pharmacy-item-form.js')) }}"></script>
@endpush
