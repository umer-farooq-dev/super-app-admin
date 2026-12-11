{{--
    One rental flow as a settings card (Figma: Release Content 28792:8499 and 28792:8904): title,
    a boxed Status switch in the head, and the trip-type checkboxes below, folded away while the
    flow is off. Used by Business Settings → Rental Booking Setup and the provider settings tabs.
    Lives inside the caller's form and needs a `.tps` ancestor (third-party-setup.css).

    @param string      $flow         driver | self
    @param int|bool    $status
    @param array       $types        checked types
    @param array|null  $allowedTypes types that may be ticked here; the rest show disabled (default: all)
    @param bool        $flowAllowed  false: switched off a level above, so the whole card is locked
    @param string|null $extraView    view rendered under the trip types (e.g. self-driven documents)
    @param array       $extraData    data for $extraView
--}}
@php
    use Modules\Rental\Support\RentalTripTypes;
    $flowTypes = RentalTripTypes::typesFor($flow);
    $allowedTypes = $allowedTypes ?? $flowTypes;
    $flowAllowed = $flowAllowed ?? true;
    $lockedNote = translate('messages.Switched off by admin for the whole platform');
@endphp
<div class="tps-card rental-flow-card" id="rental_{{ $flow }}_driven_section">
    <div class="tps-card__head align-items-center flex-wrap">
        <div class="tps-card__titles">
            <h2 class="tps-card__title">{{ $flow === RentalTripTypes::SELF ? translate('messages.self_driven') : translate('messages.driver_driven') }}</h2>
            <p class="tps-card__subtitle">
                {{ $flow === RentalTripTypes::SELF
                    ? translate('messages.Allow customers to book self driven rentals.')
                    : translate('messages.Allow customers to book driver driven rentals.') }}
            </p>
        </div>
        <div class="tps-card__aside ml-auto" style="width: 315px; max-width: 100%;">
            <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control mb-0"
                   @unless ($flowAllowed) data-toggle="tooltip" data-original-title="{{ $lockedNote }}" @endunless>
                <span class="pr-1 d-flex align-items-center switch--label">
                    <span class="line--limit-1">{{ translate('messages.Status') }}</span>
                </span>
                <input type="hidden" name="{{ $flow }}[status]" value="0">
                <input type="checkbox" class="status toggle-switch-input rental-flow-status" value="1"
                       name="{{ $flow }}[status]" id="{{ $flow }}_status"
                       {{ $status ? 'checked' : '' }} {{ $flowAllowed ? '' : 'disabled' }}>
                <span class="toggle-switch-label text">
                    <span class="toggle-switch-indicator"></span>
                </span>
            </label>
        </div>
    </div>
    <div class="tps-card__body rental-flow-body" @unless ($status) style="display: none;" @endunless>
        <div class="row g-3">
            <div class="col-12">
                <div class="tps-field form-group mb-0">
                    <span class="tps-field__label">{{ translate('messages.Trip type') }}</span>
                    <div class="form-control h-auto px-3 py-2">
                        <div class="row g-2">
                            {{-- Every flow lays its types on the driver flow's five columns, so the cards line up. --}}
                            @foreach (RentalTripTypes::DRIVER_TYPES as $type)
                                <div class="col-sm-6 col-md">
                                    @if (in_array($type, $flowTypes, true))
                                        @php($typeAllowed = $flowAllowed && in_array($type, $allowedTypes, true))
                                        <div class="custom-control custom-checkbox"
                                             @unless ($typeAllowed) data-toggle="tooltip" data-original-title="{{ $lockedNote }}" @endunless>
                                            <input type="checkbox" class="custom-control-input rental-flow-type" id="{{ $flow }}_type_{{ $type }}"
                                                   name="{{ $flow }}[types][]" value="{{ $type }}"
                                                   {{ in_array($type, $types, true) ? 'checked' : '' }} {{ $typeAllowed ? '' : 'disabled' }}>
                                            <label class="custom-control-label" for="{{ $flow }}_type_{{ $type }}">{{ RentalTripTypes::label($type) }}</label>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            @if (! empty($extraView))
                @include($extraView, $extraData ?? [])
            @endif
        </div>
    </div>
</div>
