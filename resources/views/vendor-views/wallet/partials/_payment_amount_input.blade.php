@php
    $cashPaymentStep = (float) \App\CentralLogics\Helpers::getDecimalPlaces();
    $cashPaymentMinimum = max($cashPaymentStep, (float) ($min_amount_to_pay_store ?? 0));
    $cashPaymentMaximum = max(0, (float) $wallet->collected_cash);
@endphp

<div class="form-group mb-4">
    <label class="input-label" for="cash-payment-amount">{{ translate('messages.Payment amount') }}</label>
    <input
        type="number"
        id="cash-payment-amount"
        name="amount"
        class="form-control"
        value="{{ $cashPaymentMaximum }}"
        min="{{ $cashPaymentMinimum }}"
        max="{{ $cashPaymentMaximum }}"
        step="{{ $cashPaymentStep }}"
        required
    >
    <small class="form-text text-muted">
        {{ translate('Minimum payable amount') }}: {{ \App\CentralLogics\Helpers::format_currency($cashPaymentMinimum) }}
    </small>
</div>
