<form action="{{ $routes['action'] }}"
    method="post" class="tps tps-drawer h-100 d-flex flex-column" id="pharmacy-store-form"
    data-ajax-form data-ajax-refresh="[data-ajax-region]" data-ajax-close="#pharmacy-store-drawer"
    data-has-variations="{{ count($variations) ? 'true' : 'false' }}">
    @csrf
    <div class="custom-offcanvas-header tps-drawer__head">
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ $storeItem ? translate('Edit Item') : (($routes['stores'] ?? null) ? translate('Add New Store') : translate('Add New Item')) }}</h3>
        </div>
        <button type="button" class="tps-drawer__close pharmacy-store-drawer-close" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
    </div>

    <div class="tps-drawer__body flex-grow-1">
        <div class="tps-drawer__section tps-drawer__panel d-flex align-items-center gap-3">
            <img class="avatar avatar-xl rounded border onerror-image" src="{{ $item->image_full_url }}"
                data-onerror-image="{{ asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="">
            <div class="min-w-0">
                <h5 class="mb-1 text-title">{{ $item->name }}</h5>
                <small class="d-block text-muted line--limit-1">{{ $item->short_description }}</small>
                <span class="font-weight-bold font-size-sm">{{ translate('Base Price') }} : {{ \App\CentralLogics\Helpers::format_currency($item->price) }}</span>
            </div>
        </div>

        @if ($routes['stores'] ?? null)
        <div class="tps-drawer__section">
            <label class="input-label" for="pharmacy-store-select">{{ $storeItem ? translate('messages.Store') : translate('messages.Select Store') }} @unless ($storeItem)<span class="text-danger">*</span>@endunless</label>
            @if ($storeItem)
                <input type="text" class="form-control" value="{{ $storeItem->store?->name }}" disabled>
            @else
                <select name="store_id" id="pharmacy-store-select" class="form-control" required
                    data-url="{{ $routes['stores'] }}"
                    data-module-id="{{ $item->module_id }}"
                    data-exclude-ids="{{ json_encode($excludeStoreIds) }}"
                    data-placeholder="{{ translate('messages.Select Store') }}"></select>
            @endif
        </div>
        @endif

        @if ($storeCategoryEnabled)
            <div class="tps-drawer__section {{ $storeCategories->isNotEmpty() ? '' : 'd-none' }}" id="pharmacy-store-category-section">
                <label class="input-label" for="pharmacy-store-category">{{ translate('Store Category') }} <span class="text-danger">*</span></label>
                <select name="store_category_id" id="pharmacy-store-category" class="form-control"
                    data-url="{{ $routes['storeCategories'] ?? '' }}"
                    {{ $storeCategories->isNotEmpty() ? 'required' : '' }}>
                    <option value="">{{ translate('Select store category') }}</option>
                    @foreach ($storeCategories as $storeCategory)
                        <option value="{{ $storeCategory->id }}" {{ $storeItem?->store_category_id == $storeCategory->id ? 'selected' : '' }}>{{ $storeCategory->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="tps-drawer__section">
            <p class="tps-group__label">{{ translate('Pricing Setup') }}</p>
            <div class="tps-drawer__panel">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="input-label" for="pharmacy-store-price">{{ translate('Selling Price') }} <span class="text-danger">*</span></label>
                        <input type="number" name="price" id="pharmacy-store-price" class="form-control pharmacy-store-plain" min="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}" step="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}"
                            placeholder="{{ translate('messages.Ex') }}: 10" value="{{ $storeItem?->price }}"
                            @if (count($storeItem?->variations ?? [])) disabled @endif>
                    </div>
                    <div class="col-6 error-wrapper">
                        <label class="input-label" for="pharmacy-store-discount">{{ translate('messages.Discount') }}</label>
                        <div class="pharmacy-input-combo">
                            <input type="number" name="discount" id="pharmacy-store-discount" class="form-control" min="0" step="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}"
                                placeholder="{{ translate('messages.Ex') }}: 5" value="{{ $storeItem?->discount ?? 0 }}">
                            <select name="discount_type" class="form-control pharmacy-input-combo__unit" aria-label="{{ translate('messages.Discount Type') }}">
                                <option value="percent" {{ ($storeItem?->discount_type ?? 'percent') === 'percent' ? 'selected' : '' }}>%</option>
                                <option value="amount" {{ $storeItem?->discount_type === 'amount' ? 'selected' : '' }}>{{ \App\CentralLogics\Helpers::currency_symbol() }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="input-label" for="pharmacy-store-max">{{ translate('Max. Purchase Limit (Qty)') }}</label>
                        <input type="number" name="maximum_cart_quantity" id="pharmacy-store-max" class="form-control" min="1"
                            placeholder="{{ translate('messages.Ex') }}: 50" value="{{ $storeItem?->maximum_cart_quantity }}">
                    </div>
                    <div class="col-6">
                        <label class="input-label" for="pharmacy-store-stock">{{ translate('Total Stock') }}</label>
                        <input type="number" name="stock" id="pharmacy-store-stock" class="form-control pharmacy-store-plain" min="0"
                            placeholder="{{ translate('messages.Ex') }}: 50" value="{{ $storeItem?->stock }}"
                            @if (count($storeItem?->variations ?? [])) disabled @endif>
                    </div>
                </div>
            </div>
        </div>

        @if (count($variations))
            <div class="tps-drawer__section">
                <p class="tps-group__label">{{ translate('Variation Setup') }}</p>
                @foreach ($variations as $variation)
                    <div class="tps-drawer__panel mb-3 pharmacy-store-variant">
                        <label class="d-flex justify-content-between align-items-center mb-0 cursor-pointer">
                            <span class="text-title font-weight-semibold">{{ $item->name }} {{ $variation['type'] }}</span>
                            <span class="toggle-switch toggle-switch-sm">
                                <input type="checkbox" class="toggle-switch-input pharmacy-store-variant-toggle"
                                    name="variants[{{ $variation['type'] }}][enabled]" value="1" {{ $variation['enabled'] ? 'checked' : '' }}>
                                <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                            </span>
                        </label>
                        <div class="pharmacy-store-variant-fields border-top mt-3 pt-3 {{ $variation['enabled'] ? '' : 'd-none' }}">
                            <div class="form-group">
                                <label class="input-label">{{ translate('Selling Price') }} <span class="text-danger">*</span></label>
                                <input type="number" name="variants[{{ $variation['type'] }}][price]" class="form-control" min="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}" step="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}"
                                    placeholder="{{ translate('messages.Ex') }}: 10" value="{{ $variation['price'] }}">
                            </div>
                            <div class="form-group mb-0">
                                <label class="input-label">{{ translate('Total Stock') }}</label>
                                <input type="number" name="variants[{{ $variation['type'] }}][stock]" class="form-control pharmacy-store-variant-stock" min="0"
                                    placeholder="{{ translate('messages.Ex') }}: 50" value="{{ $variation['stock'] }}">
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="custom-offcanvas-footer tps-drawer__foot">
        <button type="reset" class="btn btn--reset">{{ translate('messages.Reset') }}</button>
        <button type="submit" class="btn btn--primary">{{ $storeItem ? translate('messages.Update') : translate('messages.Add') }}</button>
    </div>
</form>
