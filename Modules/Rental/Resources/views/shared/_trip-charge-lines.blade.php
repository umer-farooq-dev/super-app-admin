{{--
    Completion charges added to a trip's bill (charges plan, step 2). Rendered inside the summary
    <dl>; their tax is already in the trip's VAT line.
    @param \Modules\Rental\Entities\Trips $trip
    @param string $ddClass  extra class for the amount cell
--}}
@php($ddClass = $ddClass ?? '')
@if ($trip->settled_at)
    @if ((float) $trip->extra_time_charge > 0)
        <dt class="col-6 font-regular">{{ translate('Extra time') }} ({{ (int) $trip->extra_time_minutes }} {{ translate('min') }})</dt>
        <dd class="col-6 {{ $ddClass }}">+ {{ \App\CentralLogics\Helpers::format_currency($trip->extra_time_charge) }}</dd>
    @endif
    @if ((float) $trip->fuel_cost > 0)
        <dt class="col-6 font-regular">{{ translate('Fuel cost') }}</dt>
        <dd class="col-6 {{ $ddClass }}">+ {{ \App\CentralLogics\Helpers::format_currency($trip->fuel_cost) }}</dd>
    @endif
    @if ((float) $trip->toll_cost > 0)
        <dt class="col-6 font-regular">{{ translate('Toll cost') }}</dt>
        <dd class="col-6 {{ $ddClass }}">+ {{ \App\CentralLogics\Helpers::format_currency($trip->toll_cost) }}</dd>
    @endif
@endif
