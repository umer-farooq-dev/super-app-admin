<tr>
    <td>{{ $serial }}</td>
    @include('admin-views.product.pharmacy-item.partials._item-cell')
    <td class="font-size-sm">
        @include('admin-views.product.pharmacy-item.partials._general-info', ['item' => $item])
    </td>
    <td class="font-weight-bold">{{ \App\CentralLogics\Helpers::format_currency($item->price) }}</td>
    <td class="text-center">{{ $item->pharmacy_store_items_count }}</td>
    <td class="text-center">{{ $item->order_count }}</td>
    <td>
        <label class="toggle-switch toggle-switch-sm" for="pharmacy-item-status-{{ $item->id }}">
            <input type="checkbox" class="toggle-switch-input redirect-url"
                id="pharmacy-item-status-{{ $item->id }}"
                data-url="{{ route('admin.item.status', [$item->id, $item->status ? 0 : 1]) }}"
                {{ $item->status ? 'checked' : '' }}>
            <span class="toggle-switch-label">
                <span class="toggle-switch-indicator"></span>
            </span>
        </label>
    </td>
    <td>
        <div class="btn--container justify-content-center">
            <a class="btn action-btn action-btn--view" href="{{ route('admin.item.view', [$item->id]) }}"
                title="{{ translate('messages.View Item') }}">
                <i class="tio-invisible"></i>
            </a>
            <a class="btn action-btn action-btn--edit" href="{{ route('admin.item.edit', [$item->id]) }}"
                title="{{ translate('messages.Edit Item') }}">
                <i class="tio-edit"></i>
            </a>
            <a class="btn action-btn action-btn--delete pharmacy-item-delete-btn" href="javascript:"
                data-id="pharmacy-item-delete-{{ $item->id }}"
                title="{{ translate('messages.Delete Item') }}">
                <i class="tio-delete-outlined"></i>
            </a>
            <form action="{{ route('admin.item.delete', [$item->id]) }}" method="post"
                id="pharmacy-item-delete-{{ $item->id }}">
                @csrf @method('delete')
            </form>
        </div>
    </td>
</tr>
