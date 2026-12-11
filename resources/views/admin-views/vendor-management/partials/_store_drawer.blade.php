{{-- A STORE request, opened from the vendor's page. Approving it requires the vendor account to be
     approved already; the controller refuses otherwise. Shared .vrd styles live in _drawer_and_deny. --}}
<style>
    .srd__cover { height: 128px; object-fit: cover; }
    .srd__identity { display: flex; gap: 14px; padding: 0 20px; }
    .srd__logo-frame { flex-shrink: 0; width: 120px; height: 120px; margin-top: -38px; padding: 10px; border-radius: 10px; background: #F7F8FA; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08); position: relative; }
    .srd__logo { width: 100px; height: 100px; border-radius: 5px; object-fit: cover; }
    .srd__name { font-size: 20px; line-height: 24px; font-weight: 700; color: #222324; margin: 12px 0 2px; }
    .srd__requested { font-size: 12px; line-height: 16px; color: #646566; }
    .srd__contact { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 18px; margin-top: 4px; font-size: 14px; line-height: 20px; color: #222324; }
    .srd__contact span { display: inline-flex; align-items: center; gap: 8px; }
    .srd__contact img { width: 18px; height: 18px; }
    /* Notices and cards stack 20px apart, 36px under the store's identity. */
    .srd__blocks { display: flex; flex-direction: column; gap: 20px; margin-top: 36px; }
    .srd__blocks > * { margin: 0 !important; }
    .srd__card-title { font-size: 16px; line-height: 22px; font-weight: 700; color: #222324; margin-bottom: 14px; }
    .srd__general { --vrd-label: 118px; }
    .srd__tin { --vrd-label: 98px; }
    .srd__file { display: flex; align-items: center; gap: 13px; height: 60px; margin-top: 18px; padding: 0 16px; border: 1px solid #E9E9E9; border-radius: 5px; background: #fff; }
    .srd__file-icon { width: 27px; height: 30px; object-fit: contain; }
    .srd__file-name { flex: 1; font-size: 12px; font-weight: 600; color: #222324; }
    .srd__download { width: 24px; height: 24px; border-radius: 50%; background: #107980; color: #fff !important; font-size: 14px; }
</style>
<div class="vrd d-flex flex-column h-100">
    <div class="vrd__header d-flex justify-content-between align-items-center flex-shrink-0">
        <div class="d-flex align-items-center gap-3">
            <h2 class="vrd__title mb-0">{{ translate('Store Details') }}</h2>
            @if($store->isDenied())
                <span class="vrd__badge vrd__badge--denied">{{ translate('Denied') }}</span>
            @elseif($store->isPendingApproval())
                <span class="vrd__badge vrd__badge--pending">{{ translate('messages.Pending') }}</span>
            @endif
        </div>
        <button type="button" class="vrd__close border-0 d-center p-0 offcanvas-close" aria-label="{{ translate('Close') }}">&times;</button>
    </div>

    <div class="flex-grow-1 overflow-auto">
        <img class="srd__cover w-100 onerror-image" data-onerror-image="{{ asset('public/assets/admin/img/900x400/img1.jpg') }}"
             src="{{ $store->cover_photo_full_url ?? asset('public/assets/admin/img/900x400/img1.jpg') }}" alt="">
        <div class="srd__identity">
            <div class="srd__logo-frame">
                <img class="srd__logo onerror-image" data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                     src="{{ $store->logo_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="">
            </div>
            <div class="min-w-0">
                <h3 class="srd__name">{{ $store->name }}</h3>
                <span class="srd__requested">{{ translate('Request at') }} {{ $requestDate }}</span>
                <div class="srd__contact">
                    <span><img src="{{ asset('public/assets/admin/img/icons/s-phone.png') }}" alt="">{{ $store->phone }}</span>
                    <span><img src="{{ asset('public/assets/admin/img/icons/s-email.png') }}" alt="">{{ $store->email }}</span>
                </div>
            </div>
        </div>

        <div class="vrd__body srd__blocks pt-0">
            @if(! $vendorApproved)
                <div class="admin-alert">
                    <span class="text-info fs-16">
                        <i class="tio-light-on"></i>
                    </span>
                    <span>{{ translate('The vendor account is not approved yet. Approve the vendor before their stores.') }}</span>
                </div>
            @endif

            @if($store->isDenied() && $store->rejection_note)
                <div class="rounded-8 p-3" style="background:#FFEDEC">
                    <strong class="d-block mb-1">{{ translate('Deny Note') }}</strong>
                    <span class="fs-13">{{ $store->rejection_note }}</span>
                </div>
            @endif

            <div class="vrd__card srd__general">
                <h4 class="srd__card-title">{{ translate('General Info') }}</h4>
                <dl class="vrd__info">
                    <dt>{{ translate('Business Type') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $store->module?->module_name ?? translate('messages.N/A') }}</dd>
                    <dt>{{ translate('Business Plan') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $businessPlan }}</dd>
                    <dt>{{ translate('Apx Delivery Time') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $store->delivery_time ?: translate('messages.N/A') }}</dd>
                    <dt>{{ translate('Business Zone') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $store->zone?->name ?? translate('messages.N/A') }}</dd>
                    <dt>{{ translate('Address') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $store->address ?: translate('messages.N/A') }}</dd>
                </dl>
                @if($store->latitude && $store->longitude)
                    <div class="vrd__map" data-drawer-map data-lat="{{ $store->latitude }}" data-lng="{{ $store->longitude }}"
                         @if($store->zone_id) data-zone-url="{{ route('admin.zone.get-coordinates', $store->zone_id) }}" @endif></div>
                @endif
            </div>

            @if($store->tin)
                <div class="vrd__card srd__tin">
                    <h4 class="srd__card-title">{{ translate('Business TIN') }}</h4>
                    <dl class="vrd__info">
                        <dt>{{ translate('Tin Number') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $store->tin }}</dd>
                        <dt>{{ translate('Expired') }}</dt><dd class="vrd__colon">:</dd><dd>{{ $tinExpireDate }}</dd>
                    </dl>
                    @if($tinFileName)
                        <div class="srd__file">
                            <img class="srd__file-icon" alt=""
                                 src="{{ asset($tinIsPdf ? 'public/assets/admin/img/pdf/pdf.png' : 'public/assets/admin/img/document.svg') }}">
                            <span class="srd__file-name">{{ $tinFileName }}</span>
                            {{-- No teal download icon in the project's assets: a tio glyph in the design's circle. --}}
                            <a class="srd__download d-center" href="{{ $store->tin_certificate_image_full_url ?? '#' }}" target="_blank" download
                               title="{{ translate('Download') }}" aria-label="{{ translate('Download') }}"><i class="tio-download-to"></i></a>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <div class="vrd__footer d-flex align-items-center gap-3 flex-shrink-0">
        @unless($store->isDenied())
            <button type="button" class="btn vrd__btn--deny"
                    data-deny-url="{{ route('admin.users.vendor.store-deny', $store->id) }}"
                    data-deny-title="{{ translate('Deny The Store Request?') }}"
                    data-deny-text="{{ translate('Are you sure to deny the store request? After you deny it, you will find it in the denied list.') }}">{{ translate('Deny') }}</button>
        @else
            {{-- VR-AP-011 C: a denied request's drawer should offer Delete where a pending one
                 offers Deny. The row on the requests tab has had this all along; the drawer had
                 not, which was the one real part of F-20. Same route and same warning as every
                 other admin store delete. --}}
            <button type="button" class="btn vrd__btn--deny form-alert"
                    @include('admin-views.vendor-management.partials._store_delete_attrs', ['formId' => 'drawer-delete-store-'.$store->id])>{{ translate('messages.Delete') }}</button>
        @endunless
        @if($vendorApproved)
            <a href="{{ route('admin.store.edit', [$store->id, 'pending' => 1, 'module_id' => $store->module_id]) }}" class="btn vrd__btn--edit d-center">{{ translate('Edit & Approve') }}</a>
            <button type="button" class="btn vrd__btn--approve form-alert" data-id="drawer-approve-store-{{ $store->id }}"
                    data-message="{{ translate('Want to approve this store?') }}">{{ translate('Approve') }}</button>
        @endif
    </div>
    <form action="{{ route('admin.users.vendor.store-approve', $store->id) }}" method="post" id="drawer-approve-store-{{ $store->id }}">@csrf</form>
    @if($store->isDenied())
        <form action="{{ route('admin.store.delete', $store->id) }}" method="post" id="drawer-delete-store-{{ $store->id }}">@csrf @method('delete')</form>
    @endif
</div>
