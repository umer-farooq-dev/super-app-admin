@php($variations = json_decode($product['variations'], true) ?? [])
@php($stock = max((int) $product->stock, 0))
@php($stock_tone = $stock === 0 ? 'danger' : ($stock <= 10 ? 'warn' : 'ok'))
@php($stock_labels = ['danger' => translate('Out of stock'), 'warn' => translate('Low stock'), 'ok' => translate('messages.In stock')])

<input type="hidden" name="product_id" value="{{ $product->id }}">

<section class="stk-card stk-item">
    <img class="stk-item__thumb" src="{{ $product['image_full_url'] ?? asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="">
    <div class="stk-item__body">
        <span class="stk-item__name" title="{{ $product->name }}">{{ $product->name }}</span>
        <span class="stk-item__id">#{{ $product->id }}</span>
    </div>
    <div class="stk-item__current">
        <span class="stk-item__label">{{ translate('Current stock') }}</span>
        <span class="stk-item__value">{{ $stock }}</span>
        <span class="stk-pill stk-pill--{{ $stock_tone }}">{{ $stock_labels[$stock_tone] }}</span>
    </div>
</section>

<div class="stk-field error-wrapper">
    <label for="total_qty" class="stk-label">{{ translate('Total quantity') }}</label>
    <div class="stk-qty">
        <i class="tio-shopping-basket-outlined stk-qty__icon" aria-hidden="true"></i>
        <input type="number" min="0" max="999999999" class="form-control" id="total_qty" name="current_stock"
               value="{{ $stock }}" {{ count($variations) > 0 ? 'readonly' : '' }}>
    </div>
    @if (count($variations) > 0)
        <p class="stk-hint">
            <i class="tio-info-outined" aria-hidden="true"></i>
            {{ translate('Calculated from the variant stock below.') }}
        </p>
    @endif
</div>

@if (count($variations) > 0)
    <section class="stk-card stk-variants">
        <div class="stk-variants__head">
            <span class="stk-variants__icon" aria-hidden="true"><i class="tio-layers-outlined"></i></span>
            <span class="stk-variants__title">{{ translate('Variants') }}</span>
            <span class="stk-count">{{ count($variations) }}</span>
        </div>
        <div class="table-responsive">
            <table class="table stk-table mb-0">
                <thead>
                    <tr>
                        <th>{{ translate('Variant') }}</th>
                        <th>{{ translate('Price') }} ({{ \App\CentralLogics\Helpers::currency_symbol() }})</th>
                        <th>{{ translate('Stock') }}</th>
                    </tr>
                </thead>
                <tbody id="set-rows">
                    @foreach ($variations as $key => $combination)
                        <tr>
                            <td>
                                <span class="stk-variant">{{ $combination['type'] }}</span>
                                <input value="{{ $combination['type'] }}" name="type[]" type="hidden">
                            </td>
                            <td class="error-wrapper">
                                <input type="number" name="price_{{ $key }}_{{ $combination['type'] }}"
                                       value="{{ $combination['price'] ?? 0 }}" min="0"
                                       step="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}" max="999999999999.999"
                                       class="form-control" aria-label="{{ translate('Price') }}">
                            </td>
                            <td class="error-wrapper">
                                <input type="number" name="stock_{{ $key }}_{{ $combination['type'] }}"
                                       value="{{ max($combination['stock'] ?? 0, 0) }}" min="0" max="999999999"
                                       class="form-control update_qty" aria-label="{{ translate('Stock') }}" required>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

<script>
    $('.update_qty').on('input', function () {
        update_qty();
    });
</script>
