<div class="btn--container justify-content-center">
    <a class="btn btn-sm action-btn action-btn--view" title="{{ translate('View') }}" href="{{ route('vendor.business.stores.show', $store->id) }}"><i class="tio-visible-outlined"></i></a>
    <a class="btn btn-sm action-btn action-btn--delete form-alert" href="javascript:" title="{{ translate('messages.Delete') }}"
       data-id="delete-store-{{ $store->id }}" data-message="{{ translate('Everything it holds goes with it: what you sell, plus coupons, ads, categories, reviews and wishlist entries. Past orders and payment records are kept. Plan time you paid for and did not use goes back to your wallet. This cannot be undone.') }}"
       data-title="{{ translate('This deletes everything in it') }}"
       data-confirm-btn="{{ translate('Continue anyway') }}"
       data-cancel-btn="{{ translate('Cancel') }}">
        <i class="tio-delete-outlined"></i>
    </a>
    <form action="{{ route('vendor.business.stores.destroy', $store->id) }}" method="post" id="delete-store-{{ $store->id }}">@csrf @method('delete')</form>
</div>
