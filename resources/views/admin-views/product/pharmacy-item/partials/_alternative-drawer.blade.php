<div id="alternative-drawer" class="custom-offcanvas d-flex flex-column justify-content-between">
    <div class="tps tps-drawer h-100 d-flex flex-column">
        <div class="custom-offcanvas-header tps-drawer__head">
            <div class="tps-card__titles">
                <h3 class="tps-card__title">{{ translate('Add Alternative') }}</h3>
            </div>
            <button type="button" class="tps-drawer__close alternative-drawer-close" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
        </div>

        <div class="tps-drawer__body flex-grow-1">
            <div class="tps-drawer__section tps-drawer__panel">
                <label class="input-label" for="alternative-search">{{ translate('Search Medicine') }}</label>
                <div class="position-relative z-index-99">
                    <input type="search" id="alternative-search" class="form-control" maxlength="191" autocomplete="off"
                        placeholder="{{ translate('messages.Type Medicine Name') }}"
                        data-url="{{ $routes['searchAlternatives'] }}"
                        data-except-id="{{ $item?->id }}">
                    <div class="list-group position-absolute w-100 bg-white border rounded shadow overflow-auto mt-1 d-none" id="alternative-search-results"></div>
                </div>
            </div>

            <div class="tps-drawer__section d-none" id="alternative-drawer-list-section">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0 text-title">{{ translate('Alternative Medicine List') }}</h5>
                    <button type="button" class="btn p-0 border-0 bg-transparent text-title" id="alternative-drawer-clear"
                        title="{{ translate('messages.Clear') }}"><i class="tio-clear"></i></button>
                </div>
                <div class="row g-3" id="alternative-drawer-list"></div>
            </div>
        </div>

        <div class="custom-offcanvas-footer tps-drawer__foot">
            <button type="button" class="btn btn--reset" id="alternative-drawer-reset">{{ translate('messages.Reset') }}</button>
            <button type="button" class="btn btn--primary" id="alternative-drawer-add">{{ translate('messages.Add') }}</button>
        </div>
    </div>
</div>
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>
