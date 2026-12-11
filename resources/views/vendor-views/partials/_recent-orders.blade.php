{{-- A pharmacy dashboard's second rail: its latest orders (VendorDashboardService::recentOrders),
     drawn as the service provider dashboard's Recent activities. --}}
<div class="mdb-card__head">
    <div class="mdb-card__heading">
        <span class="mdb-card__heading-icon mdb-tone--violet"><i class="tio-time"></i></span>
        <h2 class="mdb-card__title">{{ translate('Recent orders') }}</h2>
    </div>
    @unless ($hide_view_all ?? false)
        <a href="{{ route('vendor.order.list', ['all']) }}" class="mdb-link">{{ translate('View all') }} <i class="tio-arrow-forward"></i></a>
    @endunless
</div>

@if (count($recent_orders) > 0)
    <ul class="mdb-list">
        @foreach ($recent_orders as $order)
            <li>
                <a class="mdb-list__item" href="{{ $order['url'] }}">
                    <img class="mdb-list__media onerror-image"
                         src="{{ $order['image'] ?? asset('/public/assets/admin/img/160x160/img1.jpg') }}"
                         data-onerror-image="{{ asset('/public/assets/admin/img/160x160/img1.jpg') }}"
                         alt="" loading="lazy">
                    <span class="mdb-list__text">
                        <span class="mdb-list__name">{{ $order['name'] }}</span>
                        <span class="mdb-list__sub">{{ $order['sub'] }}</span>
                    </span>
                    <span class="mdb-metric mdb-tone--{{ $order['tone'] }}">{{ $order['status'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@else
    <div class="mdb-empty mdb-empty--rail">
        <span class="mdb-empty__icon"><i class="tio-time"></i></span>
        <p class="mdb-empty__text">{{ translate('No orders yet') }}</p>
        <p class="mdb-empty__sub">{{ translate('Orders will appear here once customers start ordering') }}</p>
    </div>
@endif
