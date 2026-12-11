{{-- A vendor ACCOUNT request, opened from the request list. Approving here approves the account
     only; each store the vendor adds later has its own request. --}}
<style>
    .vrd__avatar { width: 80px; height: 80px; border-radius: 50%; background: #F7F8FA; color: #A7A7A7; font-size: 32px; font-weight: 700; object-fit: cover; }
    .vrd__name { font-size: 20px; font-weight: 700; color: #222324; margin: 10px 0 2px; }
    .vrd__contact { font-size: 14px; line-height: 20px; color: #222324; }
    .vrd__dot { width: 6px; height: 6px; border-radius: 50%; background: #E9E9E9; }
</style>
<div class="vrd d-flex flex-column h-100">
    <div class="vrd__header d-flex justify-content-between align-items-center flex-shrink-0">
        <h2 class="vrd__title mb-0">{{ translate('Vendor Details') }}</h2>
        <button type="button" class="vrd__close border-0 d-center p-0 offcanvas-close" aria-label="{{ translate('Close') }}">&times;</button>
    </div>

    <div class="vrd__body flex-grow-1 overflow-auto">
        <div class="text-center">
            @if($vendor->image)
                <img class="vrd__avatar onerror-image" data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                     src="{{ $vendor->image_full_url }}" alt="">
            @else
                <span class="vrd__avatar d-inline-flex align-items-center justify-content-center text-uppercase">{{ mb_substr($vendor->f_name, 0, 1) }}</span>
            @endif
            <h3 class="vrd__name d-flex align-items-center justify-content-center gap-2">
                {{ trim($vendor->f_name.' '.$vendor->l_name) }}
                @if($vendor->isDenied())
                    <span class="vrd__badge vrd__badge--denied">{{ translate('Denied') }}</span>
                @elseif($vendor->isPendingApproval())
                    <span class="vrd__badge vrd__badge--pending">{{ translate('messages.Pending') }}</span>
                @else
                    <span class="vrd__badge vrd__badge--approved">{{ translate('Approved') }}</span>
                @endif
            </h3>
            <div class="vrd__contact d-flex align-items-center justify-content-center flex-wrap gap-2">
                <span>{{ $vendor->email }}</span>
                <span class="vrd__dot"></span>
                <span>{{ $vendor->phone }}</span>
            </div>
        </div>

        @if($vendor->isDenied() && $vendor->rejection_note)
            <div class="rounded-8 p-3 mt-3" style="background:#FFEDEC">
                <strong class="d-block mb-1">{{ translate('Deny Note') }}</strong>
                <span class="fs-13">{{ $vendor->rejection_note }}</span>
            </div>
        @endif

        <div class="vrd__card">
            <dl class="vrd__info">
                <dt>{{ translate('Request Date') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $requestDate }}</dd>
                <dt>{{ translate('Operational Zone') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $vendor->zone?->name ?? translate('messages.N/A') }}</dd>
                <dt>{{ translate('Operational Address') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $vendor->address ?? translate('messages.N/A') }}</dd>
            </dl>
            @if($vendor->latitude && $vendor->longitude)
                {{-- Drawn by the drawer script once this HTML is in the page: the vendor's zone and a pin on their address. --}}
                <div class="vrd__map" data-drawer-map data-lat="{{ $vendor->latitude }}" data-lng="{{ $vendor->longitude }}"
                     @if($vendor->zone_id) data-zone-url="{{ route('admin.zone.get-coordinates', $vendor->zone_id) }}" @endif></div>
            @endif
        </div>
    </div>

    <div class="vrd__footer d-flex align-items-center gap-3 flex-shrink-0">
        @if($vendor->isDenied())
            <button type="button" class="btn vrd__btn--deny form-alert" data-id="drawer-delete-vendor-{{ $vendor->id }}"
                    data-message="{{ translate('Want to delete this vendor request?') }}">{{ translate('messages.Delete') }}</button>
        @elseif($vendor->isPendingApproval())
            <button type="button" class="btn vrd__btn--deny"
                    data-deny-url="{{ route('admin.users.vendor.deny', $vendor->id) }}"
                    data-deny-title="{{ translate('Deny The Vendor Request?') }}"
                    data-deny-text="{{ translate('Are you sure to deny the vendor request? After you deny it, you will find it in the denied list.') }}">{{ translate('Deny') }}</button>
            <a href="{{ route('admin.users.vendor.edit', [$vendor->id, 'approve' => 1]) }}" class="btn vrd__btn--edit d-center">{{ translate('Edit & Approve') }}</a>
        @endif
        {{-- Nothing to approve on an account that already is: an approved vendor is taken back off
             with the status switch, which pauses their stores too. --}}
        @unless($vendor->isApproved())
            <button type="button" class="btn vrd__btn--approve form-alert" data-id="drawer-approve-vendor-{{ $vendor->id }}"
                    data-message="{{ translate('Want to approve this vendor?') }}">{{ translate('Approve') }}</button>
        @endunless
    </div>
    <form action="{{ route('admin.users.vendor.approve', $vendor->id) }}" method="post" id="drawer-approve-vendor-{{ $vendor->id }}">@csrf</form>
    <form action="{{ route('admin.users.vendor.delete', $vendor->id) }}" method="post" id="drawer-delete-vendor-{{ $vendor->id }}">@csrf @method('delete')</form>
</div>
