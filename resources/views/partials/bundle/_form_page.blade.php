<div class="content container-fluid tps">
    <div class="page-header">
        <h1 class="page-header-title">
            <span class="page-header-icon">
                <img src="{{ asset('public/assets/admin/img/items-store.png') }}" alt="">
            </span>
            <span>{{ $heading }}</span>
        </h1>
    </div>

    <form action="{{ $action }}" method="post" enctype="multipart/form-data" id="bundle-form">
        @csrf
        @include('partials.bundle._form')

        <div class="col-12 tps-actions--sticky mt-3">
            <div class="tps-card">
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-checkmark-circle-outlined"></i> {{ $submitLabel }}</button>
                </div>
            </div>
        </div>
    </form>
</div>

@include('partials.promotion._item_options_modal')
@include('partials.bundle._service_options_modal')
