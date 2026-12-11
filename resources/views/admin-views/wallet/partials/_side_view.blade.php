@php
    // The withdrawal is the vendor's: `withdraw_requests` carries a `vendor_id` and no store
    // column, and the balance below was always read off the vendor's wallet. The panel named
    // `stores->first()` instead, which is whichever store the database happened to return.
    $wdr_vendor = $withdraw->vendor;
    $wdr_balance = $wdr_vendor?->wallet?->balance;
    $wdr_method_name = $withdraw->type === 'disbursement'
        ? $withdraw->disbursementMethod?->method_name
        : $withdraw->method?->method_name;
    $wdr_method_fields = $withdraw->withdrawal_method_fields
        ? (json_decode($withdraw->withdrawal_method_fields, true) ?: [])
        : [];
    $wdr_type_labels = [
        'manual' => translate('messages.Manual'),
        'disbursement' => translate('messages.Disbursement'),
        'adjustment' => translate('messages.Adjustment'),
    ];
@endphp

<div class="wdr-panel__hero wdr-panel__hero--{{ ['pending', 'approved', 'denied'][(int) $withdraw->approved] ?? 'pending' }}">
    @include('admin-views.withdraw.partials._status-pill', ['approved' => $withdraw->approved])
    <span class="wdr-panel__amount-value">{{ \App\CentralLogics\Helpers::format_currency($withdraw['amount']) }}</span>
    <span class="wdr-panel__hero-meta"><i class="tio-receipt-outlined"></i> #{{ $withdraw->id }} &middot; {{ $wdr_type_labels[$withdraw->type] ?? $withdraw->type }}</span>
    <span class="wdr-panel__hero-meta"><i class="tio-time"></i> {{ \App\CentralLogics\Helpers::time_date_format($withdraw->created_at) }} &middot; {{ $withdraw->created_at?->diffForHumans() }}</span>
</div>

<section class="wdr-panel__section">
    <h3 class="wdr-panel__section-title">{{ translate('messages.Vendor information') }}</h3>

    @include('admin-views.withdraw.partials._payee-cell', [
        'payee_url' => $wdr_vendor ? route('admin.users.vendor.view', [$wdr_vendor->id]) : null,
        'payee_avatar' => $wdr_vendor?->image_full_url,
        'payee_name' => trim(($wdr_vendor?->f_name ?? '').' '.($wdr_vendor?->l_name ?? '')),
        'payee_sub' => $wdr_vendor?->email,
        'payee_store' => true,
        'payee_gone' => translate('messages.Vendor deleted'),
    ])

    <ul class="wdr-panel__contact">
        <li>
            <i class="tio-call-talking-quiet"></i>
            <span class="wdr-panel__contact-label">{{ translate('Phone') }}</span>
            @if($wdr_vendor?->phone)
                <a href="tel:{{ $wdr_vendor->phone }}" class="wdr-panel__contact-value">{{ $wdr_vendor->phone }}</a>
            @else
                <span class="wdr-panel__contact-value wdr-panel__empty">{{ translate('Not set') }}</span>
            @endif
        </li>
        <li>
            <i class="tio-poi-outlined"></i>
            <span class="wdr-panel__contact-label">{{ translate('Address') }}</span>
            <span class="wdr-panel__contact-value">{{ $wdr_vendor?->address ?: translate('Not set') }}</span>
            @if($wdr_vendor?->latitude && $wdr_vendor?->longitude)
                <a class="wdr-panel__map" target="_blank" rel="noopener"
                   href="https://www.google.com/maps/search/?api=1&query={{ $wdr_vendor->latitude }},{{ $wdr_vendor->longitude }}">
                    <i class="tio-map-outlined"></i> {{ translate('View map') }}
                </a>
            @endif
        </li>
    </ul>

    <div class="wdr-panel__balance">
        <span>{{ translate('messages.Vendor balance') }}</span>
        <strong>{{ $wdr_balance !== null ? \App\CentralLogics\Helpers::format_currency($wdr_balance) : '—' }}</strong>
    </div>
</section>

<section class="wdr-panel__section">
    <h3 class="wdr-panel__section-title">{{ translate('Payment information') }}</h3>
    <dl class="wdr-panel__list">
        <div>
            <dt>{{ translate('method') }}</dt>
            <dd>{{ $wdr_method_name ?? translate('No data found') }}</dd>
        </div>
        @foreach($wdr_method_fields as $key => $item)
            <div>
                <dt>{{ translate($key) }}</dt>
                <dd>{{ is_array($item) ? '' : htmlspecialchars((string) $item) }}</dd>
            </div>
        @endforeach
    </dl>
</section>

@if($withdraw->approved != 0 && $withdraw->transaction_note)
    <section class="wdr-panel__section wdr-panel__note wdr-panel__note--{{ $withdraw->approved == 1 ? 'approved' : 'denied' }}">
        <h3 class="wdr-panel__section-title">{{ $withdraw->approved == 1 ? translate('Approved note') : translate('Denied note') }}</h3>
        <p class="wdr-panel__note-body">{{ str_replace('_', ' ', $withdraw->transaction_note) }}</p>
    </section>
@endif

@if($withdraw->approved == 0)
    <div class="wdr-panel__foot">
        <button type="button" data-id="{{ $withdraw->id }}" class="btn btn-soft-danger show-deny-view"><i class="tio-clear-circle-outlined"></i> {{ translate('Deny') }}</button>
        <button type="button" data-id="{{ $withdraw->id }}" class="btn btn--primary show-approve-view"><i class="tio-checkmark-circle-outlined"></i> {{ translate('Approve') }}</button>
    </div>
@endif
