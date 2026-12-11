<td>
    <a class="itm-item" href="{{ $viewUrl ?? route('admin.item.view', [$item->id]) }}" title="{{ $item->name }}">
        <img class="itm-item__thumb onerror-image" src="{{ $item->image_full_url }}"
            data-onerror-image="{{ asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="{{ $item->name }}">
        <span class="itm-item__body">
            <span class="itm-item__name">{{ $item->name }}</span>
            <span class="itm-meta"><span class="itm-id">#{{ $item->id }}</span></span>
        </span>
    </a>
</td>
<td>
    <span class="itm-tag" title="{{ $item->category?->parent?->name ?? $item->category?->name }}">{{ $item->category?->parent?->name ?? $item->category?->name ?? translate('N/A') }}</span>
</td>
