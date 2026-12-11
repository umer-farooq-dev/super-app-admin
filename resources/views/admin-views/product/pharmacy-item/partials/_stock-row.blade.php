<tr>
    <td>{{ $serial }}</td>
    <td>
        <div class="media align-items-center">
            <img class="avatar avatar-lg mr-3 onerror-image" src="{{ $storeItem->item?->image_full_url }}"
                data-onerror-image="{{ asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="">
            <div class="media-body">
                <h5 class="mb-0 line--limit-1 max-w-220px text-title" title="{{ $storeItem->item?->name }}">{{ $storeItem->item?->name }}</h5>
                <small class="text-muted">#{{ $storeItem->item_id }}</small>
            </div>
        </div>
    </td>
    <td>{{ \Illuminate\Support\Str::limit($storeItem->store?->name, 25) }}</td>
    <td>{{ $storeItem->store?->zone?->name }}</td>
    <td>
        @if ($storeItem->stock <= 0)
            <span class="badge badge-soft-danger">{{ translate('messages.Out of stock') }}</span>
        @else
            <span class="d-block text-title font-semibold">{{ $storeItem->stock }}</span>
        @endif
        @foreach ($storeItem->variations ?? [] as $variation)
            <span class="d-block fs-12 text-muted">{{ $variation['type'] }} : {{ $variation['stock'] }}</span>
        @endforeach
        @if ($storeItem->store?->storeConfig?->minimum_stock_for_warning)
            <span class="d-block fs-12 text-muted">{{ translate('Stock alert level') }}: {{ $storeItem->store->storeConfig->minimum_stock_for_warning }}</span>
        @endif
    </td>
    <td class="text-center">
        <a class="btn action-btn action-btn--edit pharmacy-stock-edit-btn" href="javascript:"
            data-url="{{ route('admin.item.get_stock', ['id' => $storeItem->id]) }}"
            title="{{ translate('messages.Edit quantity') }}">
            <i class="tio-edit"></i>
        </a>
    </td>
</tr>
