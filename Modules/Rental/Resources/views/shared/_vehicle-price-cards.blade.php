{{--
    "Driver Driven / Self Driven Price & charges" on the vehicle details pages (Figma: Release
    Content 28792:7394): each flow's rates, discount and other charges as small label-over-value
    cells. A flow the vehicle doesn't offer says so instead.

    @param \Modules\Rental\Entities\Vehicle $vehicle   with `prices` loaded
--}}
@use('Modules\Rental\Support\RentalTripTypes')
@use('Modules\Rental\Support\RentalTripPresenter')
@use('App\CentralLogics\Helpers')
@php
    $distanceUnitLabel = $distanceUnitLabel ?? app(\App\Services\System\DistanceService::class)->unitLabel();
    $extraUnit = $vehicle->extra_time_charge_unit === 'hour' ? translate('messages.hr') : translate('messages.min');
@endphp
<div class="row g-3 mb-20">
    @foreach (RentalTripTypes::FLOWS as $flow)
        @php
            $rates = RentalTripPresenter::rates($vehicle, $flow);
            $offered = $vehicle->{"{$flow}_driven_status"} && ! empty($rates);
            [$discountType, $discount] = \Modules\Rental\Support\RentalPriceCalculator::discount($vehicle, $flow);
            $cells = [];
            foreach ($rates as $type => $price) {
                $cells[RentalTripTypes::label($type)] = Helpers::format_currency($price).'/'.RentalTripPresenter::unitLabel($type, $distanceUnitLabel);
            }
            if ($flow === RentalTripTypes::DRIVER && isset($rates[RentalTripTypes::ROUND_WAY]) && $vehicle->round_way_stay_charge > 0) {
                $cells[translate('messages.Stay charge')] = Helpers::format_currency($vehicle->round_way_stay_charge).'/'.translate('messages.day');
            }
            $cells[translate('Discount')] = $discountType == 'percent' ? $discount.'%' : Helpers::format_currency($discount);
            $cells[translate('messages.Fuel fee')] = $vehicle->customer_bears_fuel_cost ? translate('messages.Excluded') : translate('messages.Included');
            $cells[translate('messages.Toll fee')] = $vehicle->customer_bears_toll_cost ? translate('messages.Excluded') : translate('messages.Included');
            // The deposit is taken on self-driven trips only (RentalTripCharges::forVehicle).
            if ($flow === RentalTripTypes::SELF && $vehicle->security_deposit_status) {
                $cells[translate('messages.Security deposit')] = Helpers::format_currency($vehicle->security_deposit);
            }
            if ($vehicle->extra_time_charge_status) {
                $cells[translate('messages.Extra time charge')] = Helpers::format_currency($vehicle->{"{$flow}_extra_time_charge"}).'/'.$extraUnit;
            }
        @endphp
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header py-3">
                    <h5 class="card-title fs-14">
                        {{ $flow === RentalTripTypes::SELF ? translate('messages.Self driven price & charges') : translate('messages.Driver driven price & charges') }}
                    </h5>
                </div>
                <div class="card-body">
                    @if ($offered)
                        <div class="row g-3">
                            @foreach ($cells as $label => $value)
                                <div class="col-sm-4 col-6">
                                    <div class="fs-12 opacity-70">{{ $label }}</div>
                                    <div class="font-semibold text--title">{{ $value }}</div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="fs-12 opacity-70 mb-0">{{ translate('messages.This vehicle is not offered for this rental option') }}</p>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
</div>
