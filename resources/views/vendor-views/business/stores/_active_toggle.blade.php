{{-- Open / closed for customers; nothing to open while the store is under review (decision #32). --}}
@php($approved = $store->isApproved())
<form action="{{ route('vendor.business.stores.active', $store->id) }}" method="post" class="m-0 d-flex align-items-center gap-2">
    @csrf
    <label class="toggle-switch toggle-switch-sm mb-0" title="{{ $approved ? '' : translate('messages.This store is under review') }}">
        <input type="checkbox" class="toggle-switch-input" onchange="this.form.submit()"
            {{ $approved && $store->active ? 'checked' : '' }} {{ $approved ? '' : 'disabled' }}>
        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
    </label>
    {{-- The toggle alone left the vendor guessing which way it read, and for a store under review
         the state was only in a tooltip (Vendor-11). --}}
    <span class="fs-12 {{ $approved ? ($store->active ? 'text-success' : 'text-muted') : 'text-muted' }}">
        @if(! $approved)
            {{ translate('Under review') }}
        @elseif($store->active)
            {{ translate('messages.Open') }}
        @else
            {{ translate('Closed') }}
        @endif
    </span>
</form>
