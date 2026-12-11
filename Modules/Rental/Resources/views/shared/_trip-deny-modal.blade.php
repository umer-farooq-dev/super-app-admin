{{--
    Deny (a pending trip) or cancel it with a reason from the Rental Booking Setup list plus an
    optional note (Figma "Deny" popup), stored as `cancellation_reason` and `cancellation_note`.
    @param \Modules\Rental\Entities\Trips $trip
    @param string $statusUrl  POST target: the trip status route for 'canceled'
    @param string $userType   admin | provider — whose reason list to offer
--}}
@php($denyReasons = app(\Modules\Rental\Services\Trip\TripCancelReasonService::class)->activeFor($userType, ['limit' => 100])->getCollection())
<div class="modal fade" id="tripDenyModal" tabindex="-1" role="dialog" aria-labelledby="tripDenyModalLabel">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" method="POST" action="{{ $statusUrl }}">
            @csrf
            <div class="modal-header border-0 flex-column align-items-center text-center pb-0">
                <button type="button" class="close align-self-end" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <i class="tio-car fs-32 text-primary d-block mb-2" aria-hidden="true"></i>
                <h4 class="modal-title fs-18 text-title" id="tripDenyModalLabel">{{ $trip->trip_status === 'pending' ? translate('Cancel This Trip Request?') : translate('Cancel this trip?') }}</h4>
                <p class="fs-13 text-muted mb-0 mt-2">{{ $trip->trip_status === 'pending' ? translate("Please provide a reason for Cancelling the customer's Trip Request.") : translate('Please provide a reason for cancelling this trip.') }}</p>
            </div>
            <div class="modal-body p-4">
                <div class="form-group">
                    <label class="input-label" for="trip-deny-reason">{{ translate('Cancel reason') }} <span class="text-danger">*</span></label>
                    <select id="trip-deny-reason" name="cancellation_reason" class="form-control h--45px" required>
                        <option value="" disabled selected>{{ translate('Select a reason') }}</option>
                        @foreach ($denyReasons as $reason)
                            <option value="{{ $reason->reason }}">{{ $reason->reason }}</option>
                        @endforeach
                    </select>
                    @if ($denyReasons->isEmpty())
                        <small class="text-muted">{{ translate('No reasons yet. Add them in Business Settings → Rental Booking Setup.') }}</small>
                    @endif
                </div>
                <div class="form-group mb-0">
                    <label class="input-label" for="trip-deny-note">{{ translate('Note') }} <span class="text-muted">({{ translate('optional') }})</span></label>
                    <textarea id="trip-deny-note" name="cancellation_note" maxlength="1000" rows="3" class="form-control" placeholder="{{ translate('Add a note for the customer (optional)') }}"></textarea>
                </div>
            </div>
            <div class="modal-footer border-0 justify-content-center pt-0">
                <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('No, Keep') }}</button>
                <button type="submit" class="btn btn-danger">{{ translate('Yes Cancel') }}</button>
            </div>
        </form>
    </div>
</div>
