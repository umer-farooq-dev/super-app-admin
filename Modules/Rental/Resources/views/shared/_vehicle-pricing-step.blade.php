{{--
    Step 2 of the vehicle wizard — Price & charge setup (Figma: Release Content 28792:3531) — for
    the admin and vendor forms alike. Built from the panel's existing pieces: bg--secondary blocks,
    custom-checkbox, the boxed toggle-switch and the custom-group-btn discount input.

    Field names are what VehiclePricingInput reads:
      driver_driven_status, self_driven_status   (hidden: on while any of the flow's types is ticked)
      prices[driver|self][<type>][status|price]
      driver_discount(_type), self_discount(_type), round_way_stay_charge
      customer_bears_fuel_cost, customer_bears_toll_cost, security_deposit_status, security_deposit,
      extra_time_charge_status, extra_time_charge_unit, driver_extra_time_charge, self_extra_time_charge

    Only the trip types in $allowedTripTypes (platform ∩ provider, VehiclePricingInput::allowedTypes)
    can be ticked. The admin form switches the set when another provider is picked (each provider
    option carries its own in data-trip-types). A fare saved before its type was switched off is
    kept as it is and shown read-only; the server accepts it back unchanged.

    @param \Modules\Rental\Entities\Vehicle|null $vehicle   null on create
    @param string $distanceUnitLabel
    @param array|null $allowedTripTypes  {driver: [...], self: [...]}; null = platform settings only
--}}
@use('Modules\Rental\Support\RentalTripTypes')
@use('Modules\Rental\Support\VehiclePricingInput')
@php
    $vehicle = $vehicle ?? null;
    $vehicle?->loadMissing('prices');
    $platform = RentalTripTypes::platform();
    $platformTypes = VehiclePricingInput::allowedTypes(null);
    $allowedTripTypes = $allowedTripTypes ?? $platformTypes;
    $isLocked = fn ($flow, $type) => ! in_array($type, $allowedTripTypes[$flow], true) && VehiclePricingInput::isLockedFare($vehicle, $flow, $type);
    $currency = \App\CentralLogics\Helpers::currency_symbol();
    $unitFor = fn ($type) => match ($type) {
        RentalTripTypes::HOURLY => '/'.translate('messages.Hr'),
        RentalTripTypes::DAY_WISE => '/'.translate('messages.Day'),
        RentalTripTypes::MONTHLY => '/'.translate('messages.Mo'),
        default => '/'.$distanceUnitLabel,
    };
    // A new vehicle starts driver-driven, as every vehicle before the flow split was.
    $flowOn = fn ($flow) => (int) old("{$flow}_driven_status", $vehicle ? $vehicle->{"{$flow}_driven_status"} : (int) ($flow === RentalTripTypes::DRIVER));
    $typeOn = fn ($flow, $type) => (bool) old("prices.{$flow}.{$type}.status", $vehicle?->priceRow($flow, $type)?->status ?? 0);
    $charge = fn ($field, $default = 0) => old($field, $vehicle ? $vehicle->{$field} : $default);
    $amount = fn ($field) => ($value = (float) $charge($field)) > 0 ? $value : '';
@endphp

<div class="card vehicle-pricing-step" data-platform-types='@json($platformTypes)' data-allowed-types='@json($allowedTripTypes)'>
    <div class="card-header d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
            <h5 class="text-title mb-1">{{ translate('messages.Pricing & discounts') }}</h5>
            <p class="fs-12 mb-0">{{ translate('messages.Choose how this vehicle can be rented and what each trip type costs') }}</p>
        </div>
        @includeWhen($aiButton ?? false, 'rental::admin.vehicle.partials._ai_generate_btn', ['section' => 'pricing'])
    </div>
    <div class="card-body d-flex flex-column gap-20px">
        @foreach (RentalTripTypes::FLOWS as $flow)
            @php($isSelf = $flow === RentalTripTypes::SELF)
            @php($lockedTypes = array_filter(RentalTripTypes::typesFor($flow), fn ($type) => $isLocked($flow, $type)))
            {{-- A flow the admin or the provider does not offer is left out entirely, unless the
                 vehicle still holds fares saved for it, which the block lists as read-only. --}}
            <div class="bg--secondary rounded p-20 mobile-space-0 rental-flow-block {{ ($allowedTripTypes[$flow] || $lockedTypes) ? '' : 'd-none' }}" data-flow="{{ $flow }}" data-locked="{{ $lockedTypes ? 1 : 0 }}">
                <input type="hidden" name="{{ $flow }}_driven_status" value="{{ $flowOn($flow) }}" class="rental-flow-toggle">
                <div class="row g-3 align-items-center">
                    <div class="col-lg-5">
                        <h6 class="fz--14px mb-1">{{ $isSelf ? translate('messages.self_driven') : translate('messages.driver_driven') }}</h6>
                        <p class="fz-12px mb-0">
                            {{ $isSelf
                                ? translate('messages.Select the trip types you want to enable for self driven')
                                : translate('messages.Select the trip types you want to enable for driver driven') }}
                        </p>
                        @unless ($platform[$flow]['status'])
                            <p class="fz-12px text-warning mb-0 mt-1"><i class="tio-info"></i> {{ translate('messages.Switched off by admin for the whole platform') }}</p>
                        @endunless
                        @if ($lockedTypes)
                            <p class="fz-12px text-warning mb-0 mt-1">
                                <i class="tio-info"></i>
                                {{ translate('messages.Saved fares for trip types that are now switched off are kept but cannot be edited or booked') }}:
                                {{ collect($lockedTypes)->map(fn ($type) => RentalTripTypes::label($type).' ('.\App\CentralLogics\Helpers::format_currency($vehicle->priceFor($flow, $type)).')')->implode(', ') }}
                            </p>
                        @endif
                    </div>
                    <div class="col-lg-7">
                        <div class="bg-white border rounded px-3 py-3">
                            <p class="fz-12px text-muted mb-0 rental-flow-unavailable {{ $allowedTripTypes[$flow] ? 'd-none' : '' }}">
                                {{ translate('messages.No trip type of this option is offered by the admin or provider settings') }}
                            </p>
                            <div class="row g-3">
                                @foreach (RentalTripTypes::typesFor($flow) as $type)
                                    @if ($isLocked($flow, $type))
                                        {{-- Sent back as saved, so the fare stays stored. --}}
                                        <input type="hidden" name="prices[{{ $flow }}][{{ $type }}][status]" value="1">
                                        <input type="hidden" name="prices[{{ $flow }}][{{ $type }}][price]" value="{{ $vehicle->priceRow($flow, $type)->price }}">
                                        @continue
                                    @endif
                                    @continue(! in_array($type, $platformTypes[$flow], true))
                                    @php($offered = in_array($type, $allowedTripTypes[$flow], true))
                                    <div class="col-sm-4 rental-type-option {{ $offered ? '' : 'd-none' }}" data-flow="{{ $flow }}" data-type="{{ $type }}">
                                        <div class="custom-control custom-checkbox">
                                            <input type="hidden" name="prices[{{ $flow }}][{{ $type }}][status]" value="0">
                                            <input type="checkbox" class="custom-control-input rental-type-toggle" value="1"
                                                   id="price_status_{{ $flow }}_{{ $type }}"
                                                   name="prices[{{ $flow }}][{{ $type }}][status]"
                                                   data-target="#price_{{ $flow }}_{{ $type }}" {{ $offered && $typeOn($flow, $type) ? 'checked' : '' }}>
                                            <label class="custom-control-label" for="price_status_{{ $flow }}_{{ $type }}">{{ RentalTripTypes::label($type) }}</label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mt-3 pt-3 border-top rental-flow-body">
                    @foreach (RentalTripTypes::typesFor($flow) as $type)
                        @continue($isLocked($flow, $type) || ! in_array($type, $platformTypes[$flow], true))
                        @php($row = $vehicle?->priceRow($flow, $type))
                        <div class="col-md-6 col-lg-4 rental-price-field" id="price_{{ $flow }}_{{ $type }}">
                            <div class="form-group mb-0">
                                <label class="input-label" for="price_{{ $flow }}_{{ $type }}_input">{{ RentalTripTypes::label($type) }} {{ translate('messages.Fare') }} ({{ $currency }}{{ $unitFor($type) }})<span class="text-danger">*</span></label>
                                <input type="number" name="prices[{{ $flow }}][{{ $type }}][price]" id="price_{{ $flow }}_{{ $type }}_input" class="form-control"
                                       placeholder="Ex: 35.25" min="0.01" step="0.01"
                                       value="{{ old("prices.{$flow}.{$type}.price", $row && $row->price > 0 ? $row->price : '') }}">
                            </div>
                        </div>
                    @endforeach
                    @unless ($isSelf)
                        <div class="col-md-6 col-lg-4 rental-price-field" id="stay_charge_field" data-follows="#price_driver_round_way">
                            <div class="form-group mb-0">
                                <label class="input-label" for="round_way_stay_charge">
                                    {{ translate('messages.Round way stay charge') }} ({{ $currency }}/{{ translate('messages.Day') }})
                                    <span class="input-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('messages.Charged for each day between the start date and the return date of a round way trip') }}">
                                        <i class="tio-info text-muted"></i>
                                    </span>
                                </label>
                                <input type="number" name="round_way_stay_charge" id="round_way_stay_charge" class="form-control" placeholder="Ex: 20" min="0" step="0.01"
                                       value="{{ old('round_way_stay_charge', $vehicle && $vehicle->round_way_stay_charge > 0 ? $vehicle->round_way_stay_charge : '') }}">
                            </div>
                        </div>
                    @endunless
                </div>
            </div>
        @endforeach

        <div class="bg--secondary rounded p-20 mobile-space-0">
            <div class="row g-3 align-items-center">
                <div class="col-lg-5">
                    <h6 class="fz--14px mb-1">{{ translate('Give discount') }}</h6>
                    <p class="fz-12px mb-0">{{ translate('messages.Set a discount that applies to all pricing types') }}</p>
                </div>
                <div class="col-lg-7">
                    <div class="bg-white border rounded p-3">
                        <div class="row g-3">
                            @foreach (RentalTripTypes::FLOWS as $flow)
                                @php([$discountType, $discount] = $vehicle ? \Modules\Rental\Support\RentalPriceCalculator::discount($vehicle, $flow) : ['percent', 0])
                                <div class="col-sm-6 rental-discount-field" data-flow="{{ $flow }}">
                                    <div class="form-group mb-0">
                                        <label class="input-label" for="{{ $flow }}_discount">
                                            {{ $flow === RentalTripTypes::SELF ? translate('messages.Discount for self driven') : translate('messages.Discount for driver driven') }}
                                        </label>
                                        <div class="custom-group-btn border">
                                            <div class="flex-sm-grow-1">
                                                <input type="number" name="{{ $flow }}_discount" id="{{ $flow }}_discount" class="form-control h--45px border-0 pl-unset rental-discount-input"
                                                       placeholder="Ex: 5" min="0" step="0.001" value="{{ old("{$flow}_discount", $discount > 0 ? $discount : '') }}">
                                            </div>
                                            <div class="flex-shrink-0">
                                                <select name="{{ $flow }}_discount_type" class="custom-select ltr border-0 rental-discount-type">
                                                    <option value="percent" {{ old("{$flow}_discount_type", $discountType) == 'percent' ? 'selected' : '' }}>%</option>
                                                    <option value="amount" {{ old("{$flow}_discount_type", $discountType) == 'amount' ? 'selected' : '' }}>{{ $currency }}</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card mt-3 vehicle-other-charges">
    <div class="card-header">
        <div>
            <h5 class="text-title mb-1">{{ translate('messages.Other charge setup') }}</h5>
            <p class="fs-12 mb-0">{{ translate('messages.Costs the customer covers on top of the fare') }}</p>
        </div>
    </div>
    <div class="card-body d-flex flex-column gap-20px">
        <div class="bg--secondary rounded p-20 mobile-space-0">
            <div class="row g-3 align-items-center">
                <div class="col-lg-5">
                    <h6 class="fz--14px mb-1">{{ translate('messages.Fuel & toll rules') }}</h6>
                    <p class="fz-12px mb-0">{{ translate('messages.Here you can manage the fuel & toll rules & policy for this vehicle.') }}</p>
                </div>
                <div class="col-lg-7">
                    <div class="bg-white border rounded p-3">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="form-group mb-0">
                                    <label class="input-label" for="customer_bears_fuel_cost">{{ translate('messages.Customer bears fuel cost') }}</label>
                                    @include('rental::shared._vehicle-charge-switch', ['name' => 'customer_bears_fuel_cost', 'on' => (bool) $charge('customer_bears_fuel_cost')])
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group mb-0">
                                    <label class="input-label" for="customer_bears_toll_cost">{{ translate('messages.Customer bears toll cost') }}</label>
                                    @include('rental::shared._vehicle-charge-switch', ['name' => 'customer_bears_toll_cost', 'on' => (bool) $charge('customer_bears_toll_cost')])
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Only a self-driven trip takes a deposit, so the block follows the self flow (syncPricingFields). --}}
        <div class="bg--secondary rounded p-20 mobile-space-0 rental-flow-dependent" data-flow="{{ RentalTripTypes::SELF }}">
            <div class="row g-3 align-items-center">
                <div class="col-lg-5">
                    <h6 class="fz--14px mb-1">{{ translate('messages.Security deposit for self driven') }}</h6>
                    <p class="fz-12px mb-0">{{ translate('messages.Here you can manage the security deposit for this vehicle.') }}</p>
                </div>
                <div class="col-lg-7">
                    <div class="bg-white border rounded p-3">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <div class="form-group mb-0">
                                    <label class="input-label" for="security_deposit_status">{{ translate('messages.Deposit money required?') }}</label>
                                    @include('rental::shared._vehicle-charge-switch', ['name' => 'security_deposit_status', 'on' => (bool) $charge('security_deposit_status'), 'target' => '#security_deposit'])
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group mb-0">
                                    <label class="input-label" for="security_deposit">{{ translate('messages.Deposit amount') }} ({{ $currency }})<span class="text-danger rental-required-mark {{ $charge('security_deposit_status') ? '' : 'd-none' }}">*</span></label>
                                    <input type="number" name="security_deposit" id="security_deposit" class="form-control h--45px" placeholder="Ex: 100" min="0" step="0.01"
                                           value="{{ $amount('security_deposit') }}" {{ $charge('security_deposit_status') ? '' : 'disabled' }}>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg--secondary rounded p-20 mobile-space-0">
            <div class="row g-3 align-items-center">
                <div class="col-md-8">
                    <h6 class="fz--14px mb-1">{{ translate('messages.Extra time charge') }}</h6>
                    <p class="fz-12px mb-0">{{ translate('messages.Set the additional charge applied when the vehicle is returned after the scheduled rental time.') }}</p>
                </div>
                <div class="col-md-4">
                    @include('rental::shared._vehicle-charge-switch', ['name' => 'extra_time_charge_status', 'on' => (bool) $charge('extra_time_charge_status'), 'target' => '#extra_time_charge_fields'])
                </div>
            </div>
            <div class="bg-white rounded p-3 mt-3" id="extra_time_charge_fields" @unless ($charge('extra_time_charge_status')) style="display: none;" @endunless>
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="form-group mb-0">
                            <label class="input-label" for="extra_time_charge_unit">{{ translate('messages.Extra time charge unit') }}<span class="text-danger">*</span></label>
                            <select name="extra_time_charge_unit" id="extra_time_charge_unit" class="custom-select h--45px">
                                @foreach (VehiclePricingInput::EXTRA_TIME_UNITS as $unit)
                                    <option value="{{ $unit }}" {{ $charge('extra_time_charge_unit', 'minute') === $unit ? 'selected' : '' }}>
                                        {{ $unit === 'hour' ? translate('messages.Per hour') : translate('messages.Per minute') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    @foreach (RentalTripTypes::FLOWS as $flow)
                        <div class="col-md-4 rental-extra-charge-field" data-flow="{{ $flow }}">
                            <div class="form-group mb-0">
                                <label class="input-label" for="{{ $flow }}_extra_time_charge">
                                    {{ $flow === RentalTripTypes::SELF ? translate('messages.Extra charge for self driven') : translate('messages.Extra charge for driver driven') }} ({{ $currency }})<span class="text-danger">*</span>
                                </label>
                                <input type="number" name="{{ $flow }}_extra_time_charge" id="{{ $flow }}_extra_time_charge" class="form-control h--45px"
                                       placeholder="Ex: 10" min="0" step="0.01" value="{{ $amount("{$flow}_extra_time_charge") }}">
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
