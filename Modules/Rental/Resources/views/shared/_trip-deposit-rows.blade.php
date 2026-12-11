{{-- Email / PDF invoice rows for the security deposit, held apart from the bill. --}}
@php($deposit = $trip->loadMissing('deposit')->deposit)
@if ($deposit && $deposit->amount > 0)
    @foreach (array_filter([
        translate('Security deposit').' ('.translate('not in total').')' => (float) $deposit->amount,
        translate('Deposit refunded') => (float) $deposit->refunded_amount,
        translate('Deposit deducted') => (float) $deposit->deduction_amount,
    ]) as $title => $amount)
        <tr>
            <td style="width: 40%"></td>
            <td class="p-1 px-3">{{ $title }}</td>
            <td class="text-right p-1 px-3">{{ \App\CentralLogics\Helpers::format_currency($amount) }}</td>
        </tr>
    @endforeach
@endif
