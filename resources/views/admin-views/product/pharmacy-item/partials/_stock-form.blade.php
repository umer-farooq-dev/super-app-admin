<form action="{{ $action ?? route('admin.item.stock-update') }}" method="post"
    data-ajax-form data-ajax-reload>
    @csrf
    <input type="hidden" name="product_id" value="{{ $productId ?? $storeItem->id }}">
    <div class="modal-header">
        <h5 class="modal-title">{{ translate('messages.Update Stock') }}</h5>
        <button type="button" class="close" data-dismiss="modal"><span aria-hidden="true" class="tio-clear"></span></button>
    </div>
    <div class="modal-body">
        <p class="mb-3">
            <span class="text-title font-semibold">{{ $storeItem->item?->name }}</span>
            <span class="d-block fs-12 text-muted">{{ $storeItem->store?->name }}</span>
        </p>
        @forelse ($storeItem->variations ?? [] as $variation)
            <div class="form-group">
                <label class="input-label" for="variation-stock-{{ $loop->index }}">{{ $variation['type'] }}</label>
                <input type="number" min="0" max="99999999" class="form-control" id="variation-stock-{{ $loop->index }}"
                    name="variation_stock[{{ $variation['type'] }}]" value="{{ $variation['stock'] }}" required>
            </div>
        @empty
            <div class="form-group">
                <label class="input-label" for="store-item-stock">{{ translate('Total Stock') }}</label>
                <input type="number" min="0" max="99999999" class="form-control" id="store-item-stock"
                    name="stock" value="{{ $storeItem->stock }}" required>
            </div>
        @endforelse
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('messages.Cancel') }}</button>
        <button type="submit" class="btn btn--primary">{{ translate('messages.Update') }}</button>
    </div>
</form>
