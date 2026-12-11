<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Store Pricing') }}</h2>
                <p class="tps-card__subtitle">{{ translate('messages.Your store sells this item at the base price above. Set your discount, purchase limit and stock here.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
            <div class="row g-3">
                @if ($storeCategories->isNotEmpty())
                    <div class="col-sm-6 col-lg-3">
                        <div class="form-group mb-0 error-wrapper">
                            <label class="input-label" for="store_category_id">{{ translate('Store Category') }} <span class="text-danger">*</span></label>
                            <select name="store_category_id" id="store_category_id" class="form-control js-select2-custom" required>
                                <option value="" disabled {{ $storeItem?->store_category_id ? '' : 'selected' }}>{{ translate('Select store category') }}</option>
                                @foreach ($storeCategories as $storeCategory)
                                    <option value="{{ $storeCategory->id }}" {{ $storeItem?->store_category_id == $storeCategory->id ? 'selected' : '' }}>{{ $storeCategory->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @endif
                <div class="col-sm-6 col-lg-3">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="discount">{{ translate('messages.Discount') }}</label>
                        <div class="pharmacy-input-combo">
                            <input type="number" name="discount" id="discount" class="form-control" min="0" step="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}"
                                placeholder="{{ translate('messages.Ex') }}: 5" value="{{ $storeItem?->discount ?? 0 }}">
                            <select name="discount_type" class="form-control pharmacy-input-combo__unit" aria-label="{{ translate('messages.Discount Type') }}">
                                <option value="percent" {{ ($storeItem?->discount_type ?? 'percent') === 'percent' ? 'selected' : '' }}>%</option>
                                <option value="amount" {{ $storeItem?->discount_type === 'amount' ? 'selected' : '' }}>{{ \App\CentralLogics\Helpers::currency_symbol() }}</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="maximum_cart_quantity">{{ translate('Max. Purchase Limit (Qty)') }}</label>
                        <input type="number" name="maximum_cart_quantity" id="maximum_cart_quantity" class="form-control" min="1"
                            placeholder="{{ translate('messages.Ex') }}: 50" value="{{ $storeItem?->maximum_cart_quantity }}">
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="form-group mb-0 error-wrapper">
                        <label class="input-label" for="current_stock">{{ translate('Total Stock') }}</label>
                        <input type="number" name="current_stock" id="current_stock" class="form-control" min="0"
                            placeholder="{{ translate('messages.Ex') }}: 50" value="{{ $storeItem?->stock ?? 0 }}">
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
