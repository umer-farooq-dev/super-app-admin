<tr>
    <td>{{ $serial }}</td>
    <td>
        <div class="media align-items-center">
            <img class="avatar avatar-sm rounded-circle mr-2 onerror-image" src="{{ $storeItem->store?->logo_full_url }}"
                data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="">
            <div class="media-body">
                <span class="d-block text-title" title="{{ $storeItem->store?->name }}">{{ \Illuminate\Support\Str::limit($storeItem->store?->name, 25) }}</span>
                <small class="text-muted">#{{ $storeItem->store_id }}</small>
            </div>
        </div>
    </td>
    <td>{{ \App\CentralLogics\Helpers::date_format($storeItem->created_at) }}</td>
    <td>{{ \App\CentralLogics\Helpers::format_currency($storeItem->price) }}</td>
    <td>{{ $storeItem->discount_type === 'percent' ? (float) $storeItem->discount.'%' : \App\CentralLogics\Helpers::format_currency($storeItem->discount) }}</td>
    <td>{{ $storeItem->stock }}</td>
    <td>{{ $storeItem->total_order }}</td>
    <td>
        <div class="btn--container justify-content-center">
            <a class="btn action-btn action-btn--view" href="{{ route('admin.store.view', [$storeItem->store_id]) }}"
                title="{{ translate('messages.View Store') }}">
                <i class="tio-invisible"></i>
            </a>
            <a class="btn action-btn action-btn--edit pharmacy-store-drawer-open" href="javascript:"
                data-url="{{ route('admin.pharmacy-item.store-item.edit', [$storeItem->id]) }}" title="{{ translate('messages.Edit Item For This Store') }}">
                <i class="tio-edit"></i>
            </a>
            @if ($item->is_approved)
                <a class="btn action-btn action-btn--delete pharmacy-store-item-delete-btn" href="javascript:"
                    data-id="pharmacy-store-item-delete-{{ $storeItem->id }}" title="{{ translate('messages.Remove Store') }}">
                    <i class="tio-delete-outlined"></i>
                </a>
                <form action="{{ route('admin.pharmacy-item.store-item.delete', [$storeItem->id]) }}" method="post" id="pharmacy-store-item-delete-{{ $storeItem->id }}">
                    @csrf @method('delete')
                </form>
            @endif
        </div>
    </td>
</tr>
