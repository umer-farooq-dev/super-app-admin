{{-- Trip list filter sidebar fields shared by the admin and vendor trip lists. Expects $filters from TripListFilter::fromRequest(). --}}
@php($tripTypeFlows = array_fill_keys(\Modules\Rental\Support\RentalTripTypes::SELF_TYPES, 'all') + array_fill_keys(\Modules\Rental\Support\RentalTripTypes::DISTANCE_TYPES, 'driver'))
<small class="text-cap mb-3">{{ translate('Trip type') }}</small>
<select name="trip_type" id="trip_list_trip_type" class="form-control js-select2-custom">
    <option value="" {{ $filters['trip_type'] ? '' : 'selected' }}>{{ translate('messages.All') }}</option>
    @foreach($tripTypeFlows as $type => $flow)
        <option value="{{ $type }}" data-flow="{{ $flow }}" {{ $filters['trip_type'] === $type ? 'selected' : '' }}
            {{ $flow === 'driver' && $filters['driven_by'] === 'self' ? 'disabled' : '' }}>{{ \Modules\Rental\Support\RentalTripTypes::label($type) }}</option>
    @endforeach
</select>

<hr class="my-4">

<small class="text-cap mb-3">{{ translate('messages.Payment status') }}</small>
<select name="payment_status" class="form-control js-select2-custom">
    <option value="" {{ $filters['payment_status'] ? '' : 'selected' }}>{{ translate('messages.All') }}</option>
    <option value="paid" {{ $filters['payment_status'] === 'paid' ? 'selected' : '' }}>{{ translate('messages.paid') }}</option>
    <option value="unpaid" {{ $filters['payment_status'] === 'unpaid' ? 'selected' : '' }}>{{ translate('messages.unpaid') }}</option>
</select>

<hr class="my-4">

<small class="text-cap mb-3">{{ translate('messages.Instant / Scheduled') }}</small>
<select name="booking_type" class="form-control js-select2-custom">
    <option value="" {{ $filters['booking_type'] ? '' : 'selected' }}>{{ translate('messages.All') }}</option>
    <option value="instant" {{ $filters['booking_type'] === 'instant' ? 'selected' : '' }}>{{ translate('messages.Instant') }}</option>
    <option value="scheduled" {{ $filters['booking_type'] === 'scheduled' ? 'selected' : '' }}>{{ translate('messages.Scheduled') }}</option>
</select>

@foreach([['from_date', 'to_date', translate('messages.Booking date')], ['schedule_from', 'schedule_to', translate('messages.Schedule date')]] as [$fromKey, $toKey, $rangeLabel])
    <hr class="my-4">
    <small class="text-cap mb-3">{{ $rangeLabel }}</small>
    <div class="row trip-list-date-range">
        <div class="col-12">
            <div class="form-group m-0">
                <input type="date" name="{{ $fromKey }}" class="form-control trip-list-date-from" id="{{ $fromKey }}" value="{{ $filters[$fromKey] }}" aria-label="{{ $rangeLabel }}">
            </div>
        </div>
        <div class="col-12 text-center">----{{ translate('messages.to') }}----</div>
        <div class="col-12">
            <div class="form-group">
                <input type="date" name="{{ $toKey }}" class="form-control trip-list-date-to" id="{{ $toKey }}" value="{{ $filters[$toKey] }}" aria-label="{{ $rangeLabel }}">
            </div>
        </div>
    </div>
@endforeach

@push('script_2')
    <script>
        "use strict";
        $(function () {
            const $tripType = $('#trip_list_trip_type');
            const $form = $tripType.closest('form');

            // Self-driven trips are only ever hourly, day wise or monthly.
            $form.find('select[name="driven_by"]').on('change', function () {
                const self = $(this).val() === 'self';
                $tripType.find('option[data-flow="driver"]').prop('disabled', self);
                if (self && $tripType.find('option:selected').data('flow') === 'driver') {
                    $tripType.val('');
                }
                $tripType.trigger('change.select2');
            });

            $form.on('submit', function (e) {
                let invalid = false;
                $form.find('.trip-list-date-range').each(function () {
                    const from = $(this).find('.trip-list-date-from').val();
                    const to = $(this).find('.trip-list-date-to').val();
                    if (from && to && to < from) invalid = true;
                });
                if (invalid) {
                    e.preventDefault();
                    toastr.error('{{ translate('messages.End date must be on or after the start date') }}');
                }
            });
        });
    </script>
@endpush
