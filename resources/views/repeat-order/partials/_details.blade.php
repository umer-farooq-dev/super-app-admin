<div class="card mb-3">
    <div class="card-body">
        <a href="{{ route($routes['list'], ['status' => 'all']) }}" class="text-primary fs-12 d-inline-block mb-2"><i class="tio-arrow-backward"></i> {{ translate('Back to order list') }}</a>
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <div>
                <h3 class="mb-1">{{ translate('Repeat order') }} #{{ $root->repeatRootId() }} <i class="tio-repeat text-primary"></i></h3>
                <div class="fs-12 text-muted">{{ translate('Order date') }} : {{ $orderDate }}</div>
                <div class="fs-12 text-muted">{{ translate('Store') }} : {{ $root->store?->name }}</div>
            </div>
            <div class="text-right">
                <a href="{{ route($routes['repeatInvoice'], ['id' => $root->id]) }}" class="btn btn--primary btn-sm mb-2" target="_blank" rel="noopener"><i class="tio-print"></i> {{ translate('messages.Print invoice') }}</a>
                <div><span class="badge {{ $statusBadge[$summary['status']] ?? 'badge-soft-dark' }}">{{ $statusLabels[$summary['status']] ?? $summary['status'] }}</span>@if ($summary['is_overdue']) <span class="badge badge-soft-danger">{{ translate('Overdue') }}</span>@endif</div>
            </div>
        </div>
    </div>

    @if ($summary['next_upcoming'])
        <div class="card-body border-top">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="mb-0">{{ translate('Next upcoming') }} #{{ $summary['next_upcoming']->display_id }}
                    <span class="badge {{ $statusBadge[$summary['next_upcoming']->order_status] ?? 'badge-soft-dark' }} ml-1">{{ $statusLabels[$summary['next_upcoming']->order_status] ?? $summary['next_upcoming']->order_status }}</span>
                </h5>
                <a href="{{ route($routes['details'], ['id' => $summary['next_upcoming']->id]) }}" class="btn btn-outline-primary btn-sm">{{ translate('View details') }}</a>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-4 fs-12">
                <div class="rounded px-3 py-2 border">
                    {{ translate('Scheduled at') }} : <span class="text-muted">{{ $dates[$summary['next_upcoming']->id]->format('D, d M Y h:i a') }}</span>
                </div>
                <div>
                    <span class="text-muted d-block">{{ translate('Order amount') }}</span>
                    <strong>{{ \App\CentralLogics\Helpers::format_currency($summary['next_upcoming']->order_amount) }}</strong>
                </div>
                <div>
                    <span class="text-muted d-block">{{ translate('Payment status') }}</span>
                    <strong class="{{ $summary['next_upcoming']->payment_status === 'paid' ? 'text-success' : 'text-danger' }}">{{ $paymentLabels[$summary['next_upcoming']->payment_status] ?? $summary['next_upcoming']->payment_status }}</strong>
                </div>
            </div>
        </div>
    @endif

    <div class="card-body border-top">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">{{ translate('All order summary') }}</h4>
            <a href="{{ route($routes['repeat'], ['id' => $root->id, 'tab' => 'log']) }}" class="text-primary fs-12">{{ translate('View all orders') }}</a>
        </div>
        <div class="row fs-12">
            <div class="col-md-6">
                <dl class="row mb-0">
                    <dt class="col-6 text-muted font-weight-normal">{{ translate('Total order') }}</dt><dd class="col-6">: {{ $summary['total_orders'] }}</dd>
                    <dt class="col-6 text-muted font-weight-normal">{{ translate('Order type') }}</dt><dd class="col-6 text-capitalize">: {{ $repeatTypeLabel }}</dd>
                    @foreach ($scheduleRows as $label => $value)
                        <dt class="col-6 text-muted font-weight-normal">{{ $label }}</dt><dd class="col-6">: {{ $value }}</dd>
                    @endforeach
                </dl>
            </div>
            <div class="col-md-6">
                <dl class="row mb-0">
                    <dt class="col-6 text-muted font-weight-normal">{{ translate('Completed') }}</dt><dd class="col-6">: {{ $summary['completed'] }}</dd>
                    <dt class="col-6 text-muted font-weight-normal">{{ translate('Canceled') }}</dt><dd class="col-6">: {{ $summary['canceled'] }}</dd>
                    <dt class="col-6 text-muted font-weight-normal">{{ translate('messages.Payment') }}</dt><dd class="col-6">: {{ translate('messages.cash_on_delivery') }}</dd>
                    <dt class="col-6 text-muted font-weight-normal">{{ translate('Total amount') }}</dt><dd class="col-6 font-weight-bold">: {{ \App\CentralLogics\Helpers::format_currency($summary['total_amount']) }}</dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="card-body border-top px-0">
        <h4 class="px-3 mb-3">{{ translate('Billing summary') }} <span class="fs-12 text-muted font-weight-normal">({{ translate('per order') }})</span></h4>
        <div class="table-responsive">
            <table class="table table-borderless table-thead-bordered table-align-middle mb-0">
                <thead class="thead-light">
                    <tr>
                        <th>#</th>
                        <th>{{ translate('Item details') }}</th>
                        <th class="text-center">{{ translate('Qty') }}</th>
                        <th class="text-right">{{ translate('Price') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $line)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>
                                <div class="odv-item">
                                    <span class="odv-item__thumb">
                                        <img class="onerror-image" src="{{ $line['image'] ?? asset('public/assets/admin/img/100x100/2.png') }}" data-onerror-image="{{ asset('public/assets/admin/img/100x100/2.png') }}" alt="{{ $line['name'] }}">
                                    </span>
                                    <div class="odv-item__body">
                                        <strong class="odv-item__name">{{ $line['name'] }}</strong>
                                        @if ($line['variant'])<span class="d-block text-muted fs-12">{{ $line['variant'] }}</span>@endif
                                    </div>
                                </div>
                            </td>
                            <td class="text-center">{{ $line['quantity'] }}</td>
                            <td class="text-right">{{ \App\CentralLogics\Helpers::format_currency($line['price']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="odv-summary-wrap">
            <dl class="odv-summary">
                <dt class="col-6">{{ translate('messages.Items price') }} <span class="text-muted fs-12">({{ translate('Orders') }} × {{ $summary['total_orders'] }})</span></dt>
                <dd class="col-6">{{ \App\CentralLogics\Helpers::format_currency($billing['items_price']) }}</dd>
                @if ($billing['addon_cost'] > 0)
                    <dt class="col-6">{{ translate('messages.Addon cost') }}</dt>
                    <dd class="col-6">{{ \App\CentralLogics\Helpers::format_currency($billing['addon_cost']) }}</dd>
                @endif
                <dt class="col-6">{{ translate('messages.subtotal') }} @if ($root->tax_status === 'included')({{ translate('TAX included') }})@endif</dt>
                <dd class="col-6">{{ \App\CentralLogics\Helpers::format_currency($billing['items_price'] + $billing['addon_cost']) }}</dd>
                <dt class="col-6">{{ translate('Discount') }}</dt>
                <dd class="col-6">- {{ \App\CentralLogics\Helpers::format_currency($billing['discount']) }}</dd>
                <dt class="col-6">{{ translate('Coupon discount') }}</dt>
                <dd class="col-6">- {{ \App\CentralLogics\Helpers::format_currency($billing['coupon_discount']) }}</dd>
                @foreach (['extra_discount' => 'Extra discount', 'referral_discount' => 'Referral discount', 'pro_discount' => 'messages.Pro discount', 'pro_delivery_discount' => 'messages.Pro delivery discount'] as $key => $label)
                    @if ($billing[$key] > 0)
                        <dt class="col-6">{{ translate($label) }}</dt>
                        <dd class="col-6">- {{ \App\CentralLogics\Helpers::format_currency($billing[$key]) }}</dd>
                    @endif
                @endforeach
                @if ($root->tax_status !== 'included')
                    <dt class="col-6">{{ translate('VAT/tax') }}</dt>
                    <dd class="col-6">+ {{ \App\CentralLogics\Helpers::format_currency($billing['tax']) }}</dd>
                @endif
                @if ($billing['extra_packaging'] > 0)
                    <dt class="col-6">{{ translate('messages.Extra Packaging Amount') }}</dt>
                    <dd class="col-6">+ {{ \App\CentralLogics\Helpers::format_currency($billing['extra_packaging']) }}</dd>
                @endif
                <dt class="col-6">{{ translate('Delivery fee') }}</dt>
                <dd class="col-6">+ {{ \App\CentralLogics\Helpers::format_currency($billing['delivery_fee']) }}</dd>
                <dt class="col-6">{{ translate('Deliveryman tips') }}</dt>
                <dd class="col-6">+ {{ \App\CentralLogics\Helpers::format_currency($billing['dm_tips']) }}</dd>
                <dt class="col-6">{{ \App\CentralLogics\Helpers::additional_charge_label() }}</dt>
                <dd class="col-6">+ {{ \App\CentralLogics\Helpers::format_currency($billing['additional_charge']) }}</dd>
                <div class="odv-summary__rule"></div>
                <dt class="col-6 odv-summary__total-label">{{ translate('messages.Total') }} {{ $root->tax_status === 'included' ? '('.translate('TAX included').')' : '' }}</dt>
                <dd class="col-6 odv-summary__total-value">{{ \App\CentralLogics\Helpers::format_currency($summary['total_amount']) }}</dd>
            </dl>
        </div>
    </div>
</div>
