{{--
    Email / PDF invoice rows for the completion charges added to a trip's total (charges plan, step 2).
    @param \Modules\Rental\Entities\Trips $trip
--}}
@php
    $rentalExtraRows = [];
    if ($trip->settled_at) {
        foreach (['extra_time_charge' => translate('Extra time'), 'fuel_cost' => translate('Fuel cost'), 'toll_cost' => translate('Toll cost')] as $field => $title) {
            if ((float) $trip->{$field} > 0) {
                $rentalExtraRows[] = [$title, $trip->{$field}];
            }
        }
    }
@endphp
@foreach ($rentalExtraRows as [$title, $amount])
    <tr>
        <td style="width: 40%"></td>
        <td class="p-1 px-3">{{ $title }}</td>
        <td class="text-right p-1 px-3">{{ \App\CentralLogics\Helpers::format_currency($amount) }}</td>
    </tr>
@endforeach
