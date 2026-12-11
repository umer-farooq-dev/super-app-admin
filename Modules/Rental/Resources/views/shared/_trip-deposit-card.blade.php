{{--
    A self-driven trip's security deposit and the customer's request for it (Figma "Deposit
    Request" card): status, amount, how it was paid, the request method and the payment info the
    customer gave, the deduction once approved, and every movement. The admin approves from here;
    the provider sees it read-only.
    @param \Modules\Rental\Entities\Trips $trip   (with deposit, depositLedger loaded)
    @param bool $canManage                          admin only
--}}
@php($deposit = $trip->loadMissing('deposit')->deposit)
@if ($deposit && $deposit->amount > 0)
    @php($canManage = $canManage ?? false)
    @php($claimed = $deposit->claimed_at !== null)
    @php($badge = ['unpaid' => ['badge-soft-danger', 'Unpaid'], 'paid' => ['badge-soft-info', $trip->trip_status === 'completed' || $trip->trip_status === 'canceled' ? 'Not claimed' : 'Held'],
        'claimed' => ['badge-soft-info', 'Under review'], 'settled' => ['badge-soft-success', 'Approved']][$deposit->status] ?? ['badge-soft-secondary', $deposit->status])
    <div class="card mb-3">
        <div class="card-header justify-content-start gap-2 py-3">
            <h5 class="card-title mb-0">{{ $claimed ? translate('Deposit request') : translate('Security deposit') }}</h5>
            <span class="badge {{ $badge[0] }}">{{ translate($badge[1]) }}</span>
        </div>
        <div class="card-body">
            @if ($deposit->status === 'unpaid')
                <p class="fs-12 text-danger mb-2">{{ translate('The trip can be confirmed once the customer pays the deposit.') }}</p>
            @endif
            <div class="bg-light rounded p-3">
                <dl class="row fs-13 mb-0">
                    <dt class="col-6 font-regular">{{ translate('Deposit money') }}</dt>
                    <dd class="col-6 text-right mb-1 font-bold">{{ \App\CentralLogics\Helpers::format_currency($deposit->amount) }}</dd>
                    @if ($deposit->payment_method)
                        <dt class="col-6 font-regular">{{ translate('Paid by') }}</dt>
                        <dd class="col-6 text-right mb-1 text-capitalize">{{ str_replace('_', ' ', $deposit->payment_method) }}</dd>
                    @endif
                    @if ($claimed)
                        <dt class="col-6 font-regular">{{ translate('Request method') }}</dt>
                        <dd class="col-6 text-right mb-0">{{ $deposit->claim_method === 'offline' ? translate('Offline payment') : translate('Wallet') }}</dd>
                    @endif
                </dl>
            </div>

            @if ($deposit->claim_method === 'offline' && ! empty($deposit->claim_info))
                <h6 class="mt-3 mb-2">{{ translate('Given payment method info') }}</h6>
                <dl class="row fs-13 mb-0">
                    <dt class="col-6 font-regular">{{ translate('Payment method') }}</dt>
                    <dd class="col-6 text-right mb-1">{{ $deposit->claim_info['method_name'] ?? '' }}</dd>
                    @foreach (\Illuminate\Support\Arr::except($deposit->claim_info, ['method_id', 'method_name']) as $field => $value)
                        <dt class="col-6 font-regular text-capitalize">{{ translate(str_replace('_', ' ', $field)) }}</dt>
                        <dd class="col-6 text-right mb-1 text-break">{{ $value }}</dd>
                    @endforeach
                </dl>
            @endif

            @if ($deposit->status === 'settled')
                <dl class="row fs-13 mt-3 mb-0">
                    <dt class="col-6 font-regular">{{ translate('Returned') }}</dt>
                    <dd class="col-6 text-right mb-1">{{ \App\CentralLogics\Helpers::format_currency($deposit->refunded_amount) }}</dd>
                    @if ($deposit->deduction_amount > 0)
                        <dt class="col-6 font-regular">{{ translate('Deduction amount') }}</dt>
                        <dd class="col-6 text-right mb-1 text-danger">{{ \App\CentralLogics\Helpers::format_currency($deposit->deduction_amount) }}</dd>
                    @endif
                </dl>
                @if ($deposit->deduction_amount > 0 && $deposit->deduction_reason)
                    <div class="border border-danger rounded p-2 mt-2 fs-12">
                        <span class="text-danger">{{ translate('Deduction reason') }}:</span> <span class="text-break">{{ $deposit->deduction_reason }}</span>
                    </div>
                @endif
            @endif

            @if ($trip->relationLoaded('depositLedger') && $trip->depositLedger->isNotEmpty())
                <div class="bg-light rounded p-2 mt-3">
                    @foreach ($trip->depositLedger as $entry)
                        <div class="d-flex justify-content-between fs-12 mb-1">
                            <span class="text-capitalize">{{ translate(str_replace('_', ' ', $entry->type)) }}
                                <span class="text-muted">· {{ \App\CentralLogics\Helpers::time_date_format($entry->created_at) }}</span></span>
                            <span class="font-semibold">{{ \App\CentralLogics\Helpers::format_currency($entry->amount) }}</span>
                        </div>
                        @if ($entry->note)
                            <div class="fs-12 text-muted mb-1 text-break">{{ $entry->note }}</div>
                        @endif
                    @endforeach
                </div>
            @endif

            @if ($canManage && $deposit->status === 'claimed')
                <button type="button" class="btn btn--primary w-100 mt-3"
                        data-toggle="modal" data-target="#depositApproveModal"
                        data-url="{{ route('admin.rental.trip.deposit-approve', $trip->id) }}"
                        data-amount="{{ $deposit->amount }}"
                        data-amount-label="{{ \App\CentralLogics\Helpers::format_currency($deposit->amount) }}">{{ translate('Approve request') }}</button>
            @endif
        </div>
    </div>
@endif
