@php($module_type = Config::get('module.current_module_type'))
@php($item_label = match ($module_type) { 'food' => translate('Food'), 'ecommerce' => translate('products'), default => translate('Items') })
@php($item_icon = match ($module_type) { 'food' => 'tio-restaurant', 'pharmacy' => 'tio-medicaments', default => 'tio-shopping-basket' })
@php($store_label = match ($module_type) { 'food' => translate('restaurants'), 'grocery' => translate('Grocery stores'), default => translate('Stores') })
@php($kpis = [
    ['label' => $item_label, 'icon' => $item_icon, 'tone' => 'teal', 'total' => $data['total_items'], 'new' => $data['new_items'], 'url' => route('admin.item.list')],
    ['label' => translate('Orders'), 'icon' => 'tio-receipt-outlined', 'tone' => 'blue', 'total' => $data['total_orders'], 'new' => $data['new_orders'], 'url' => route('admin.order.list', ['all'])],
    ['label' => $store_label, 'icon' => 'tio-shop-outlined', 'tone' => 'amber', 'total' => $data['total_stores'], 'new' => $data['new_stores'], 'url' => route('admin.store.list')],
    ['label' => translate('customers'), 'icon' => 'tio-user-big-outlined', 'tone' => 'violet', 'total' => $data['total_customers'], 'new' => $data['new_customers'], 'url' => route('admin.users.customer.list')],
])
@php($status_groups = [
    translate('Active orders') => [
        ['label' => translate('Unassigned orders'), 'icon' => 'tio-hourglass-outlined', 'tone' => 'blue', 'count' => $data['searching_for_dm'], 'status' => 'searching_for_deliverymen'],
        ['label' => translate('Accepted by deliveryman'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'teal', 'count' => $data['accepted_by_dm'], 'status' => 'accepted'],
        ['label' => $module_type == 'food' ? translate('Cooking') : translate('Packaging'), 'icon' => $module_type == 'food' ? 'tio-restaurant' : 'tio-shopping-basket-outlined', 'tone' => 'amber', 'count' => $data['preparing_in_rs'], 'status' => 'processing'],
        ['label' => translate('Out for delivery'), 'icon' => 'tio-bike', 'tone' => 'violet', 'count' => $data['picked_up'], 'status' => 'item_on_the_way'],
    ],
    translate('Closed orders') => [
        ['label' => translate('Delivered'), 'icon' => 'tio-done', 'tone' => 'green', 'count' => $data['delivered'], 'status' => 'delivered'],
        ['label' => translate('Canceled'), 'icon' => 'tio-clear-circle-outlined', 'tone' => 'red', 'count' => $data['canceled'], 'status' => 'canceled'],
        ['label' => translate('Refunded'), 'icon' => 'tio-restore', 'tone' => 'orange', 'count' => $data['refunded'], 'status' => 'refunded'],
        ['label' => translate('Payment failed'), 'icon' => 'tio-error-outlined', 'tone' => 'slate', 'count' => $data['refund_requested'], 'status' => 'failed'],
    ],
])
@php($status_total = collect($status_groups)->flatten(1)->sum('count'))

<div class="mdb-kpis">
    @foreach($kpis as $kpi)
        <a class="mdb-kpi mdb-tone--{{ $kpi['tone'] }}" href="{{ $kpi['url'] }}">
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="{{ $kpi['icon'] }}"></i></span>
                <i class="tio-arrow-forward mdb-kpi__go"></i>
            </span>
            <span class="mdb-kpi__label">{{ $kpi['label'] }}</span>
            <span class="mdb-kpi__value">{{ number_format($kpi['total']) }}</span>
            <span class="mdb-kpi__foot">
                <span class="mdb-delta{{ $kpi['new'] > 0 ? '' : ' mdb-delta--flat' }}">
                    @if($kpi['new'] > 0)<i class="tio-trending-up"></i>@endif
                    {{ number_format($kpi['new']) }}
                </span>
                <span>{{ translate('newly added') }}</span>
            </span>
        </a>
    @endforeach
</div>

@foreach($status_groups as $group_label => $statuses)
    <div class="mdb-status-group">
        <div class="mdb-status-group__label">{{ $group_label }}</div>
        <div class="mdb-statuses">
            @foreach($statuses as $status)
                @php($share = $status_total > 0 ? round($status['count'] / $status_total * 100) : 0)
                <a class="mdb-status mdb-tone--{{ $status['tone'] }}" href="{{ route('admin.order.list', [$status['status']]) }}">
                    <span class="mdb-status__row">
                        <span class="mdb-status__icon"><i class="{{ $status['icon'] }}"></i></span>
                        <span class="mdb-status__label">{{ $status['label'] }}</span>
                        <span class="mdb-status__count">{{ number_format($status['count']) }}</span>
                    </span>
                    <span class="mdb-status__row">
                        <span class="mdb-status__bar flex-grow-1"><span style="width: {{ $share }}%"></span></span>
                        <span class="mdb-status__share">{{ $share }}%</span>
                    </span>
                </a>
            @endforeach
        </div>
    </div>
@endforeach
