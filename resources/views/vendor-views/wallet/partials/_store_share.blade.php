{{--
    The selected store's share of the vendor wallet (multi-store plan, decision #18): its earnings
    and the admin's commission. Read-only — cash in hand, withdrawals and payouts are the vendor's.
    $store, $summary (OrderTransactionService::storeWalletSummary)
--}}
<div class="card mb-3">
    <div class="card-header">
        <div>
            <h5 class="card-title mb-1">{{ translate('This store') }}: {{ $store->name }}</h5>
            <p class="fs-12 mb-0">{{ translate('What this store has earned. Withdrawals, payouts and cash in hand are shared by all your stores, above.') }}</p>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            {{-- Not "Total earning": the tile above is the wallet's own running total, which also
                 carries what a self-delivery store earned on delivery charges and tips. This one
                 is SUM(store_amount) from the order rows -- the store's share of the goods only.
                 Two different figures, so two different words (QA Vendor-56). --}}
            @foreach([
                'total_earning' => translate('Order earning'),
                'admin_commission' => translate('Admin commission'),
                'todays_earning' => translate('Today'),
                'this_week_earning' => translate('This week'),
                'this_month_earning' => translate('This month'),
            ] as $key => $label)
                <div class="col-sm-6 col-lg">
                    <div class="bg-light rounded p-3 h-100">
                        <span class="d-block fs-18 font-bold text-title">{{ \App\CentralLogics\Helpers::format_currency($summary[$key]) }}</span>
                        <span class="text-muted fs-12">{{ $label }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
