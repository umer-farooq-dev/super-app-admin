{{--
    "Vehicle Information" and "Vehicle Identity Information" on the vehicle details pages
    (Figma: Release Content 28792:7394): the specs as a four-column label : value grid, then one
    small card per identical vehicle (VIN and registration), scrolling sideways when there are many.

    @param \Modules\Rental\Entities\Vehicle $vehicle   with brand, category and vehicleIdentities loaded
--}}
@php
    $columns = [
        [
            translate('Brand') => $vehicle?->brand?->name,
            translate('Category') => $vehicle?->category?->name,
            translate('Type') => translate($vehicle->type),
        ],
        [
            translate('Air condition') => $vehicle->air_condition ? translate('messages.Yes') : translate('messages.No'),
            translate('Transmission') => str_replace('_', ' ', translate($vehicle->transmission_type)),
            translate('Seating capacity') => $vehicle->seating_capacity,
        ],
        [
            translate('messages.Bag capacity') => $vehicle->bag_capacity,
            translate('Fuel type') => translate($vehicle->fuel_type),
            translate('Model') => $vehicle->model,
        ],
        [
            translate('Engine capacity') => $vehicle->engine_capacity ? $vehicle->engine_capacity.' cc' : null,
            translate('Engine power') => $vehicle->engine_power ? $vehicle->engine_power.' hp' : null,
        ],
    ];
@endphp
<div class="card mb-20">
    <div class="card-header py-3">
        <h5 class="card-title fs-14">{{ translate('messages.Vehicle information') }}</h5>
    </div>
    <div class="card-body">
        <div class="row g-3">
            @foreach ($columns as $column)
                <div class="col-sm-6 col-lg-3">
                    @foreach ($column as $label => $value)
                        <div class="d-flex {{ $loop->last ? '' : 'mb-2' }}">
                            <span class="min-w-110px opacity-lg">{{ $label }}</span>
                            <span class="font-semibold text--title">: {{ filled($value) ? Str::limit((string) $value, 20) : translate('messages.N/A') }}</span>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</div>

<div class="card mb-20">
    <div class="card-header py-3">
        <h5 class="card-title fs-14">{{ translate('messages.Vehicle identity information') }}</h5>
    </div>
    <div class="card-body">
        <div class="d-flex gap-3 overflow-auto pb-1">
            @forelse ($vehicle->vehicleIdentities as $identity)
                <div class="border rounded p-3 flex-shrink-0" style="min-width: 240px;">
                    <div class="font-semibold text--title mb-2">{{ translate('Vehicle') }} {{ $loop->iteration }}</div>
                    <div class="d-flex fs-12">
                        <span class="min-w-110px opacity-lg">{{ translate('VIN number') }}</span>
                        <span class="text--title">: {{ $identity->vin_number }}</span>
                    </div>
                    <div class="d-flex fs-12">
                        <span class="min-w-110px opacity-lg">{{ translate('Registration no.') }}</span>
                        <span class="text--title">: {{ $identity->license_plate_number }}</span>
                    </div>
                </div>
            @empty
                <p class="fs-12 opacity-70 mb-0">{{ translate('No data found') }}</p>
            @endforelse
        </div>
    </div>
</div>
