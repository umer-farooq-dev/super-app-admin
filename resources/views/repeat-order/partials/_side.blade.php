<div class="card mb-3">
    <div class="card-body">
        <h5 class="mb-3"><i class="tio-wallet"></i> {{ translate('messages.Payment') }}
            <span class="badge {{ $paymentStatus === 'paid' ? 'badge-soft-success' : 'badge-soft-danger' }} ml-1">{{ $paymentLabels[$paymentStatus] }}</span>
        </h5>
        <dl class="row fs-12 mb-0">
            <dt class="col-5 text-muted font-weight-normal">{{ translate('Payment method') }}</dt><dd class="col-7">: {{ translate('messages.cash_on_delivery') }}</dd>
            <dt class="col-5 text-muted font-weight-normal">{{ translate('Amount') }}</dt><dd class="col-7">: {{ \App\CentralLogics\Helpers::format_currency($summary['total_amount']) }}</dd>
        </dl>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h5 class="mb-3">{{ translate('Order status') }}</h5>
        <div class="form-control bg-light mb-3">{{ $statusLabels[$summary['status']] ?? $summary['status'] }}</div>
        @if ($parentStatus === 'pending')
            <a href="{{ route($routes['status'], ['id' => $root->repeatRootId(), 'order_status' => 'confirmed']) }}" class="btn btn--primary btn-block mb-2">{{ translate('Accept repeat order') }}</a>
        @endif
        @if ($cancelBlockReason === null)
            <button type="button" class="btn btn-outline-danger btn-block" data-toggle="modal" data-target="#cancel-series-modal">
                <i class="tio-clear-circle"></i> {{ translate('Cancel repeat order') }}
            </button>
        @else
            <p class="fs-12 text-muted mb-0">{{ $cancelBlockReason }}</p>
        @endif
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="odv-sec__head">
            <span class="odv-sec__icon"><i class="tio-user"></i></span>
            <h2 class="odv-sec__title">{{ translate('Customer information') }}</h2>
        </div>
        @if ($root->customer)
            <{{ isset($routes['customer']) ? 'a' : 'div' }} class="odv-party" @isset($routes['customer']) href="{{ route($routes['customer'], [$root->customer->id]) }}" @endisset>
                @include('partials._user-avatar', [
                    'imageUrl'     => $root->customer->image_full_url,
                    'proStatus'    => $root->customer->pro_status ?? false,
                    'size'         => 44,
                    'wrapperClass' => 'odv-party__avatar',
                    'alt'          => $root->customer->f_name,
                ])
                <div class="odv-party__body">
                    <span class="odv-party__name">{{ $root->customer->f_name . ' ' . $root->customer->l_name }}</span>
                    <div class="odv-party__meta">
                        <span><i class="tio-shopping-basket-outlined"></i>{{ $root->customer->orders_count }} {{ translate('messages.Orders') }}</span>
                        <span><i class="tio-call-talking-quiet"></i>{{ $root->customer->phone }}</span>
                        <span><i class="tio-email"></i>{{ $root->customer->email }}</span>
                    </div>
                </div>
            </{{ isset($routes['customer']) ? 'a' : 'div' }}>
        @else
            <div class="odv-empty">{{ translate('No data found') }}</div>
        @endif

        <div class="odv-sec__head mt-4">
            <span class="odv-sec__icon"><i class="tio-truck"></i></span>
            <h2 class="odv-sec__title">{{ translate('Delivery information') }}</h2>
        </div>
        <div class="odv-kv">
            <div class="odv-kv__row">
                <span class="odv-kv__label">{{ translate('Name') }}</span>
                <span class="odv-kv__value">
                    {{ $address['contact_person_name'] ?? translate('messages.N/A') }}
                    @if (filled($address['contact_person_number'] ?? null))
                        <a class="deco-none" href="tel:{{ $address['contact_person_number'] }}">({{ $address['contact_person_number'] }})</a>
                    @endif
                </span>
            </div>
            @if (filled($address['house'] ?? null) || filled($address['floor'] ?? null) || filled($address['road'] ?? null))
                <div class="odv-kv__row odv-kv__inline">
                    @foreach (['house' => 'House', 'floor' => 'Floor', 'road' => 'Road'] as $key => $label)
                        @if (filled($address[$key] ?? null))
                            <span class="odv-kv__pair">
                                <span class="odv-kv__label">{{ translate($label) }}</span>
                                <span class="odv-kv__value">{{ $address[$key] }}</span>
                            </span>
                        @endif
                    @endforeach
                </div>
            @endif
            @if (filled($address['address'] ?? null))
                <div class="odv-kv__row">
                    <span class="odv-kv__label">{{ translate('Location') }}</span>
                    <span class="odv-kv__value">
                        @if (filled($address['latitude'] ?? null) && filled($address['longitude'] ?? null))
                            <a target="_blank" class="deco-none" href="http://maps.google.com/maps?z=12&t=m&q=loc:{{ $address['latitude'] }}+{{ $address['longitude'] }}">{{ $address['address'] }}</a>
                        @else
                            {{ $address['address'] }}
                        @endif
                    </span>
                </div>
            @endif
        </div>
    </div>
</div>

@if ($root->store)
    <div class="card mb-3">
        <div class="card-body">
            <div class="odv-sec__head">
                <span class="odv-sec__icon"><i class="tio-shop"></i></span>
                <h2 class="odv-sec__title">{{ translate('Store information') }}</h2>
            </div>
            <{{ isset($routes['store']) ? 'a' : 'div' }} class="odv-party odv-party--store" @isset($routes['store']) href="{{ route($routes['store'], [$root->store->id, 'module_id' => $root->module_id]) }}" @endisset>
                <div class="odv-party__avatar">
                    <img class="onerror-image"
                         data-onerror-image="{{ asset('public/assets/admin/img/100x100/1.png') }}"
                         src="{{ $root->store->logo_full_url ?? asset('public/assets/admin/img/100x100/1.png') }}"
                         alt="{{ $root->store->name }}">
                </div>
                <div class="odv-party__body">
                    <span class="odv-party__name">
                        {{ $root->store->name }}
                        @include('partials._verified_store_badge', ['store' => $root->store])
                    </span>
                    <div class="odv-party__meta">
                        <span><i class="tio-shopping-basket-outlined"></i>{{ $root->store->orders_count }} {{ translate('messages.Orders') }}</span>
                        <span><i class="tio-call-talking-quiet"></i>{{ $root->store->phone }}</span>
                        <span><i class="tio-email"></i>{{ $root->store->email }}</span>
                    </div>
                </div>
            </{{ isset($routes['store']) ? 'a' : 'div' }}>
            <div class="odv-kv mt-3">
                <div class="odv-kv__row">
                    <span class="odv-kv__label">{{ translate('messages.Address') }}</span>
                    <span class="odv-kv__value">
                        <a target="_blank" class="deco-none" href="http://maps.google.com/maps?z=12&t=m&q=loc:{{ $root->store->latitude }}+{{ $root->store->longitude }}">{{ $root->store->address }}</a>
                    </span>
                </div>
            </div>
        </div>
    </div>
@endif
