{{--
    A vehicle's rates, in the label : value rows the vehicle list and details already use.

    @param \Modules\Rental\Entities\Vehicle $vehicle   with `prices` loaded
    @param bool $compact   lists show only the lowest rate on offer
--}}
@use('Modules\Rental\Support\RentalTripTypes')
@use('Modules\Rental\Support\RentalTripPresenter')
@use('App\CentralLogics\Helpers')
@php($distanceUnitLabel = $distanceUnitLabel ?? app(\App\Services\System\DistanceService::class)->unitLabel())
@if ($compact ?? false)
    @php($startFrom = RentalTripPresenter::startFrom($vehicle))
    <div>
        <span class="opacity-lg">{{ translate('messages.Start from') }}: </span>
        <span class="font-semibold">{{ $startFrom !== null ? Helpers::format_currency($startFrom) : translate('messages.N/A') }}</span>
    </div>
@else
    @foreach (RentalTripTypes::FLOWS as $flow)
        @php($rates = RentalTripPresenter::rates($vehicle, $flow))
        @continue(! $vehicle->{"{$flow}_driven_status"} || empty($rates))
        @php([$discountType, $discount] = \Modules\Rental\Support\RentalPriceCalculator::discount($vehicle, $flow))
        <div class="font-semibold text--title {{ $loop->first ? '' : 'mt-2' }}">{{ RentalTripTypes::flowLabel($flow) }}</div>
        @foreach ($rates as $type => $price)
            <div class="d-flex">
                <span class="min-w-110px">{{ RentalTripTypes::label($type) }}</span>
                <span class="font-semibold">: {{ Helpers::format_currency($price) }}/{{ RentalTripPresenter::unitLabel($type, $distanceUnitLabel) }}</span>
            </div>
        @endforeach
        @if ($flow === RentalTripTypes::DRIVER && isset($rates[RentalTripTypes::ROUND_WAY]) && $vehicle->round_way_stay_charge > 0)
            <div class="d-flex">
                <span class="min-w-110px">{{ translate('messages.Stay charge') }}</span>
                <span class="font-semibold">: {{ Helpers::format_currency($vehicle->round_way_stay_charge) }}/{{ translate('Day') }}</span>
            </div>
        @endif
        <div class="d-flex">
            <span class="min-w-110px">{{ translate('Discount') }}</span>
            <span class="font-semibold">: {{ $discountType == 'percent' ? $discount.' %' : Helpers::format_currency($discount) }}</span>
        </div>
    @endforeach
@endif
