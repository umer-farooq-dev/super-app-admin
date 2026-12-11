<tr>
    <td>{{ $serial }}</td>
    @include('admin-views.product.pharmacy-item.partials._item-cell')
    <td class="font-size-sm">
        @include('admin-views.product.pharmacy-item.partials._general-info', ['item' => $item])
    </td>
    <td class="font-weight-bold">{{ \App\CentralLogics\Helpers::format_currency($item->price) }}</td>
    <td>
        {{ $item->requesterPharmacyStoreItem?->store?->name ?? translate('N/A') }}
        @if ($item->pharmacy_item_details?->is_rejected)
            <span class="d-block fs-12 text-danger line--limit-2 max-w-220px" title="{{ $item->pharmacy_item_details->note }}">{{ $item->pharmacy_item_details->note }}</span>
        @endif
    </td>
    <td>
        <div class="table-actions justify-content-center">
            <a class="btn action-pill action-pill--approve" href="javascript:"
                data-ajax-action="{{ route('admin.item.approved', ['id' => $item->id]) }}"
                data-ajax-method="get"
                data-ajax-confirm="{{ translate('messages.You want to approve this product') }}"
                data-ajax-confirm-yes="{{ translate('Approve') }}"
                data-ajax-remove="closest:tr"
                data-ajax-refresh="[data-ajax-region]">
                <i class="tio-checkmark-circle-outlined"></i>
                <span>{{ translate('Approve') }}</span>
            </a>

            @if ($item->pharmacy_item_details?->is_rejected)
                <span class="action-pill action-pill--done"
                    title="{{ translate('messages.Already denied — approve to publish it anyway') }}">
                    <i class="tio-remove-circle-outlined"></i>
                    <span>{{ translate('Denied') }}</span>
                </span>
            @else
                <a class="btn action-pill action-pill--deny pharmacy-item-deny-btn" href="javascript:" data-id="{{ $item->id }}">
                    <i class="tio-remove-circle-outlined"></i>
                    <span>{{ translate('Deny') }}</span>
                </a>
            @endif

            <span class="table-actions__sep" aria-hidden="true"></span>

            <a class="btn action-btn action-btn--view" href="{{ route('admin.item.requested_item_view', [$item->id]) }}"
                title="{{ translate('View details') }}" aria-label="{{ translate('View details') }}">
                <i class="tio-visible"></i>
            </a>
            <a class="btn action-btn action-btn--edit" href="{{ route('admin.item.edit', [$item->id]) }}"
                title="{{ translate('Edit item') }}" aria-label="{{ translate('Edit item') }}">
                <i class="tio-edit"></i>
            </a>
        </div>
    </td>
</tr>
