{{--
    VIN / license plate rows of the vehicle wizard (one per unit). The first row carries the "+"
    button (shown while "Same model multiple vehicles" is ticked); the vehicle-create / vehicle-edit
    scripts add rows after the last one. Every row needs both values, unique system-wide
    (VehicleFormInput::rules).

    @param array $identities  list of [vin_number, license_plate_number]; at least one row is drawn
--}}
@php
    $identities = array_values($identities ?? []) ?: [['', '']];
@endphp
@foreach ($identities as $index => [$vin, $plate])
    <div class="d-flex gap-20px flex-column flex-md-row equal-width {{ $index > 0 ? 'new-added' : '' }}" @if ($index === 0) id="input-container" @endif>
        <div class="form-group mb-0">
            <label class="input-label">{{ translate('VIN number') }}<span class="text-danger">*</span></label>
            <input type="text" name="vehicle[vin_number][]" class="form-control" maxlength="255"
                   placeholder="{{ translate('messages.Type VIN number') }}" value="{{ $vin }}" required>
            @error('vehicle.vin_number.'.$index)
                <span class="text-danger fs-12">{{ $message }}</span>
            @enderror
        </div>
        <div class="form-group mb-0">
            <label class="input-label">{{ translate('License plate number') }}<span class="text-danger">*</span></label>
            <input type="text" name="vehicle[license_plate_number][]" class="form-control" maxlength="255"
                   placeholder="{{ translate('messages.Type license plate number') }}" value="{{ $plate }}" required>
            @error('vehicle.license_plate_number.'.$index)
                <span class="text-danger fs-12">{{ $message }}</span>
            @enderror
        </div>
        @if ($index === 0)
            <button type="button"
                    data-vin="{{ translate('VIN number') }}"
                    data-license="{{ translate('License plate number') }}"
                    data-vin-placeholder="{{ translate('messages.Type VIN number') }}"
                    data-license-placeholder="{{ translate('messages.Type license plate number') }}"
                    class="btn plus-btn shadow-none text--primary p-0 fs-32 lh--1 text-left mt-md-4 add-btn">
                <i class="tio-add-circle-outlined"></i>
            </button>
        @else
            <button type="button" class="btn vin-remove-btn shadow-none text--danger p-0 fs-32 lh--1 text-left mt-md-4">
                <i class="tio-clear-circle-outlined"></i>
            </button>
        @endif
    </div>
@endforeach
