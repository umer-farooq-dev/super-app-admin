{{--
    One rental flow's switch and trip-type checkboxes, shared by the admin Rental Booking Setup,
    the admin provider settings and the vendor provider setup. Built from the panel's existing
    toggle-switch and the trip-type checkbox the vehicle form already uses — no new component.

    @param string $flow         driver | self
    @param string $namePrefix   field name prefix, e.g. "driver" → driver[status], driver[types][]
    @param int    $status
    @param array  $types        checked types
    @param array  $allTypes     the flow's types, in display order
    @param array  $allowedTypes types that may be switched on here (others show disabled)
    @param bool   $flowAllowed  false greys the whole flow out (switched off a level above)
--}}
@php
    $flowAllowed = $flowAllowed ?? true;
    $allowedTypes = $allowedTypes ?? $allTypes;
@endphp
<div class="row g-3 rental-flow-fields" data-flow="{{ $flow }}">
    <div class="col-sm-6 col-lg-4">
        <div class="form-group mb-0">
            <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                <span class="pr-1 gap-1 d-flex align-items-center switch--label">
                    <span class="line--limit-1">{{ $flow === 'self' ? translate('messages.self_driven') : translate('messages.driver_driven') }}</span>
                    @unless($flowAllowed)
                        <span class="form-label-secondary d-flex" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('messages.Switched off by admin for the whole platform') }}">
                            <i class="tio-info text-muted"></i>
                        </span>
                    @endunless
                </span>
                <input type="hidden" name="{{ $namePrefix }}[status]" value="0">
                <input type="checkbox" class="status toggle-switch-input rental-flow-status" value="1"
                       name="{{ $namePrefix }}[status]" id="{{ $namePrefix }}_status"
                       {{ $status == 1 ? 'checked' : '' }} {{ $flowAllowed ? '' : 'disabled' }}>
                <span class="toggle-switch-label text">
                    <span class="toggle-switch-indicator"></span>
                </span>
            </label>
        </div>
    </div>
    <div class="col-12">
        <div class="row g-2">
            @foreach($allTypes as $type)
                @php($typeAllowed = $flowAllowed && in_array($type, $allowedTypes, true))
                <div class="col-sm-6 col-lg-3">
                    <div class="form-group mb-0">
                        <div class="p-0 resturant-type-group">
                            <label class="d-flex mb-0 form-check item" @unless($typeAllowed) data-toggle="tooltip" data-original-title="{{ translate('messages.Switched off by admin for the whole platform') }}" @endunless>
                                <input class="form-check-input rental-flow-type" type="checkbox" name="{{ $namePrefix }}[types][]" value="{{ $type }}"
                                       {{ in_array($type, $types, true) ? 'checked' : '' }} {{ $typeAllowed ? '' : 'disabled' }}>
                                <span class="form-check-label ml-2 mt-1">
                                    <span class="title-clr d-block fz--14px">{{ \Modules\Rental\Support\RentalTripTypes::label($type) }}</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
