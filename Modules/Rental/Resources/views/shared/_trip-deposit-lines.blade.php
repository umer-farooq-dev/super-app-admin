{{--
    The security deposit under an invoice total: held apart from the bill, so never part of it.
    @param \Modules\Rental\Entities\Trips $trip
--}}
@php($deposit = $trip->loadMissing('deposit')->deposit)
@if ($deposit && $deposit->amount > 0)
    <dt class="col-6 opacity-70">{{ translate('Security deposit') }} ({{ translate('not in total') }}):</dt>
    <dd class="col-6">{{ \App\CentralLogics\Helpers::format_currency($deposit->amount) }}</dd>
    @if ((float) $deposit->refunded_amount > 0)
        <dt class="col-6 opacity-70">{{ translate('Deposit refunded') }}:</dt>
        <dd class="col-6">{{ \App\CentralLogics\Helpers::format_currency($deposit->refunded_amount) }}</dd>
    @endif
    @if ((float) $deposit->deduction_amount > 0)
        <dt class="col-6 opacity-70">{{ translate('Deposit deducted') }}:</dt>
        <dd class="col-6">{{ \App\CentralLogics\Helpers::format_currency($deposit->deduction_amount) }}</dd>
    @endif
@endif
