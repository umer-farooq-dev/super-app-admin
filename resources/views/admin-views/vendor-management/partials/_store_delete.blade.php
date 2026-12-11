{{-- Delete one store of the vendor: refused while it has running orders; unused plan time is refunded. --}}
<a class="btn btn-sm action-btn action-btn--delete form-alert" href="javascript:" title="{{ translate('messages.Delete') }}"
   @include('admin-views.vendor-management.partials._store_delete_attrs', ['formId' => 'delete-store-'.$store->id])>
    <i class="tio-delete-outlined"></i>
</a>
<form action="{{ route('admin.store.delete', $store->id) }}" method="post" id="delete-store-{{ $store->id }}" class="d-none">@csrf @method('delete')</form>
