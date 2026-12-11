@php($module_type = \Illuminate\Support\Facades\Config::get('module.current_module_type'))
@php($is_service = $module_type === 'service')
@php($type_labels = [
    'store_wise' => $is_service ? translate('Provider wise') : translate('messages.store_wise'),
    'zone_wise' => translate('Zone wise'),
    'free_delivery' => translate('Free delivery'),
    'first_order' => $is_service ? translate('First booking') : translate('messages.first_order'),
    'pro_customer' => translate('Pro customer'),
    'default' => translate('Default'),
])
@php($is_free_delivery = $coupon->coupon_type === 'free_delivery')
@php($is_percent = $coupon->discount_type !== 'amount')
@php($discount_text = $is_percent
    ? rtrim(rtrim(number_format((float) $coupon->discount, 2, '.', ''), '0'), '.') . '%'
    : \App\CentralLogics\Helpers::format_currency($coupon->discount))
@php($starts = $coupon->start_date ? \Carbon\Carbon::parse($coupon->start_date)->startOfDay() : null)
@php($expires = $coupon->expire_date ? \Carbon\Carbon::parse($coupon->expire_date)->startOfDay() : null)
@php($today = \Carbon\Carbon::now()->startOfDay())
@php($lifecycle = match (true) {
    $coupon->coupon_type === 'pro_customer' || ! $starts || ! $expires => null,
    $today->lt($starts) => 'scheduled',
    $today->gt($expires) => 'ended',
    default => 'running',
})
@php($lifecycle_chips = [
    'running' => ['cpd-chip--ok', 'tio-play-circle-outlined', translate('messages.Running')],
    'scheduled' => ['cpd-chip--wait', 'tio-time', translate('messages.Scheduled')],
    'ended' => ['cpd-chip--muted', 'tio-checkmark-circle-outlined', translate('messages.Expired')],
])

<div class="modal-body cpd">
    <div class="cpd-ticket">
        <div class="cpd-ticket__stub">
            @if($is_free_delivery)
                <i class="tio-truck fs-24"></i>
                <span class="cpd-ticket__value cpd-ticket__value--text">{{ translate('Free delivery') }}</span>
            @else
                <span class="cpd-ticket__value">{{ $discount_text }}</span>
                <span class="cpd-ticket__caption">{{ translate('Discount') }}</span>
            @endif
        </div>
        <div class="cpd-ticket__body">
            <h3 class="cpd-ticket__title">{{ $coupon->title }}</h3>
            <div class="cpd-chips">
                <span class="cpd-chip">{{ $type_labels[$coupon->coupon_type] ?? $coupon->coupon_type }}</span>
                <span class="cpd-chip {{ $coupon->status ? 'cpd-chip--ok' : 'cpd-chip--muted' }}">
                    {{ $coupon->status ? translate('messages.Active') : translate('messages.Inactive') }}
                </span>
                @if($lifecycle)
                    <span class="cpd-chip {{ $lifecycle_chips[$lifecycle][0] }}">
                        <i class="{{ $lifecycle_chips[$lifecycle][1] }}"></i> {{ $lifecycle_chips[$lifecycle][2] }}
                    </span>
                @endif
            </div>
            @if($coupon->coupon_type !== 'pro_customer' && $starts && $expires)
                <p class="cpd-ticket__when">
                    <i class="tio-calendar"></i>
                    <strong>{{ \App\CentralLogics\Helpers::date_format($coupon->start_date) }}</strong>
                    <span>-</span>
                    <strong>{{ \App\CentralLogics\Helpers::date_format($coupon->expire_date) }}</strong>
                </p>
            @endif
        </div>
    </div>

    <div class="cpd-code">
        <label class="cpd-code__label" for="coupon_code">{{ translate('Coupon code') }}</label>
        <div class="cpd-code__field">
            <input type="text" id="coupon_code" class="cpd-code__input" value="{{ $coupon->code }}" readonly>
            <button type="button" class="cpd-code__copy copy-to-clipboard" data-id="coupon_code"
                    data-copied="{{ translate('Code copied') }}"
                    data-copy-failed="{{ translate('The code could not be copied') }}"
                    title="{{ translate('Copy the code') }}" aria-label="{{ translate('Copy the code') }}">
                <i class="tio-copy"></i>
            </button>
        </div>
    </div>

    <dl class="cpd-facts">
        @if($coupon->coupon_type === 'store_wise')
            <div class="cpd-fact">
                <dt>{{ $is_service ? translate('Selected provider') : translate('Selected store') }}</dt>
                <dd class="{{ $coupon->store ? '' : 'is-empty' }}">{{ $coupon->store?->name ?? translate('Not set yet') }}</dd>
            </div>
        @elseif(count($zoneData) > 0)
            <div class="cpd-fact cpd-fact--wide">
                <dt>{{ translate('Selected zones') }}</dt>
                <dd>
                    <span class="cpd-tags">
                        @foreach($zoneData as $zone)
                            <span class="cpd-tag">{{ $zone->name }}</span>
                        @endforeach
                    </span>
                </dd>
            </div>
        @endif

        <div class="cpd-fact">
            <dt>{{ $module_type === 'rental' ? translate('Min trip amount') : translate('Min purchase') }}</dt>
            <dd>{{ \App\CentralLogics\Helpers::format_currency($coupon->min_purchase) }}</dd>
        </div>

        @if(! $is_free_delivery && $is_percent)
            <div class="cpd-fact">
                <dt>{{ translate('Max discount') }}</dt>
                <dd>{{ \App\CentralLogics\Helpers::format_currency($coupon->max_discount) }}</dd>
            </div>
        @endif

        <div class="cpd-fact">
            <dt>{{ translate('Limit for same user') }}</dt>
            <dd class="{{ $coupon->limit ? '' : 'is-empty' }}">{{ $coupon->limit ?: translate('No limit') }}</dd>
        </div>

        <div class="cpd-fact">
            <dt>{{ translate('Total uses') }}</dt>
            <dd>{{ (int) $coupon->total_uses }}</dd>
        </div>

        <div class="cpd-fact cpd-fact--wide">
            <dt>{{ translate('Selected customer') }}</dt>
            <dd>
                @if($selectedCustomers === 'all' || count($selectedCustomers ?? []) === 0)
                    {{ translate('All customers') }}
                @else
                    <span class="cpd-tags">
                        @foreach($selectedCustomers as $customer)
                            <span class="cpd-tag">{{ trim($customer->f_name . ' ' . $customer->l_name) }}</span>
                        @endforeach
                    </span>
                @endif
            </dd>
        </div>
    </dl>
</div>
