<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Add Alternative Medicine') }}</h2>
            </div>
            <div class="tps-card__aside">
                <button type="button" class="btn btn--primary" id="alternative-drawer-open">
                    <i class="tio-add-circle"></i> {{ translate('Add Alternative') }}
                </button>
            </div>
        </div>
        <div class="tps-card__body">
            <div class="row g-3" id="alternative-selected-list">
                @foreach ($item?->alternatives ?? [] as $alternative)
                    @include('admin-views.product.pharmacy-item.partials._alternative-card', ['alternative' => $alternative])
                @endforeach
            </div>
        </div>
    </div>
</div>
