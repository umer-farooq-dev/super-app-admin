{{--
    Completing a trip settles what it owes beyond the fare (charges plan, step 2): the return time
    drives extra time, and the provider enters fuel and toll when the customer bears them. The
    preview is the same calculation the server will save.
    @param \Modules\Rental\Entities\Trips $trip
    @param string $statusUrl   POST target: the trip status route for 'completed'
    @param string $previewUrl  GET settlement-preview route
--}}
@php
    $terms = collect(data_get($trip->charges_snapshot, 'lines', []));
    $bearsFuel = $terms->contains(fn ($t) => ! empty($t['customer_bears_fuel_cost']));
    $bearsToll = $terms->contains(fn ($t) => ! empty($t['customer_bears_toll_cost']));
@endphp
<div class="modal fade" id="tripCompleteModal" tabindex="-1" role="dialog" aria-labelledby="tripCompleteModalLabel">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" method="POST" action="{{ $statusUrl }}" id="trip-complete-form"
              data-preview-url="{{ $previewUrl }}">
            @csrf
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon" aria-hidden="true"><i class="tio-checkmark-circle-outlined"></i></span>
                <h4 class="modal-title" id="tripCompleteModalLabel">{{ translate('Complete trip') }} #{{ $trip->id }}</h4>
                <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="Close"><span class="tio-clear" aria-hidden="true"></span></button>
            </div>
            <div class="modal-body p-4">
                <div class="form-group">
                    <label class="input-label" for="trip-returned-at">{{ translate('Returned at') }}</label>
                    <input type="datetime-local" id="trip-returned-at" name="returned_at" class="form-control h--45px trip-settle-input"
                           value="{{ now()->format('Y-m-d\TH:i') }}" required>
                    <small class="d-block text-danger" id="trip-returned-at-error" hidden></small>
                    @if ($trip->estimated_trip_end_time)
                        <small class="text-muted">{{ translate('Scheduled end') }}: {{ \App\CentralLogics\Helpers::time_date_format($trip->estimated_trip_end_time) }}</small>
                    @endif
                </div>
                @if ($bearsFuel || $bearsToll)
                    <div class="row">
                        @if ($bearsFuel)
                            <div class="col-sm-6 form-group">
                                <label class="input-label" for="trip-fuel-cost">{{ translate('Fuel cost') }} ({{ \App\CentralLogics\Helpers::currency_symbol() }})</label>
                                <input type="number" min="0" step="0.01" id="trip-fuel-cost" name="fuel_cost" class="form-control h--45px trip-settle-input" placeholder="0">
                            </div>
                        @endif
                        @if ($bearsToll)
                            <div class="col-sm-6 form-group">
                                <label class="input-label" for="trip-toll-cost">{{ translate('Toll cost') }} ({{ \App\CentralLogics\Helpers::currency_symbol() }})</label>
                                <input type="number" min="0" step="0.01" id="trip-toll-cost" name="toll_cost" class="form-control h--45px trip-settle-input" placeholder="0">
                            </div>
                        @endif
                    </div>
                @endif
                <div class="form-group">
                    <label class="input-label" for="trip-settlement-note">{{ translate('Note') }} <span class="text-muted">({{ translate('optional') }})</span></label>
                    <textarea id="trip-settlement-note" name="settlement_note" maxlength="500" rows="2" class="form-control"></textarea>
                </div>

                <div class="bg-light rounded p-3">
                    <h6 class="mb-2">{{ translate('Charges on completion') }}</h6>
                    <dl class="row mb-0 fs-13" id="trip-settle-preview">
                        <dt class="col-7 font-regular">{{ translate('Extra time') }} (<span data-settle="late_minutes">0</span> {{ translate('min') }})</dt>
                        <dd class="col-5 text-right mb-1" data-settle="extra_time_charge">-</dd>
                        <dt class="col-7 font-regular">{{ translate('Extra time tax') }}</dt>
                        <dd class="col-5 text-right mb-1" data-settle="extra_time_tax">-</dd>
                        @if ($bearsFuel)
                            <dt class="col-7 font-regular">{{ translate('Fuel cost') }}</dt>
                            <dd class="col-5 text-right mb-1" data-settle="fuel_cost">-</dd>
                        @endif
                        @if ($bearsToll)
                            <dt class="col-7 font-regular">{{ translate('Toll cost') }}</dt>
                            <dd class="col-5 text-right mb-1" data-settle="toll_cost">-</dd>
                        @endif
                        <dt class="col-7 font-bold">{{ translate('Total extra') }}</dt>
                        <dd class="col-5 text-right font-bold mb-0" data-settle="extras_total">-</dd>
                    </dl>
                    <small class="d-block text-muted mt-2">{{ translate('These are added to the trip total. The customer pays the total after the trip.') }}</small>
                </div>
                @if ($trip->loadMissing('deposit')->deposit?->status === 'paid')
                    <div class="bg-light rounded p-3 mt-2">
                        <h6 class="mb-2">{{ translate('Security deposit') }}</h6>
                        <dl class="row mb-0 fs-13">
                            <dt class="col-7 font-regular">{{ translate('Deposit held') }}</dt>
                            <dd class="col-5 text-right mb-0" data-settle="security_deposit">-</dd>
                        </dl>
                        <small class="d-block text-muted mt-2">{{ translate('The deposit is settled apart from the bill: the customer claims it once the fare is paid, and the admin approves the request.') }}</small>
                    </div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('Cancel') }}</button>
                <button type="submit" class="btn btn--primary">{{ translate('Complete trip') }}</button>
            </div>
        </form>
    </div>
</div>

<script>
    "use strict";
    (function () {
        const form = document.getElementById('trip-complete-form');
        if (!form) return;
        const currency = @json(\App\CentralLogics\Helpers::currency_symbol());
        const money = (value) => currency + Number(value || 0).toFixed(2);
        const error = document.getElementById('trip-returned-at-error');
        const submit = form.querySelector('button[type="submit"]');
        let timer;

        // A refused return time (in the future, or before the trip started) comes back as 422.
        function showError(message) {
            error.textContent = message || '';
            error.hidden = !message;
            submit.disabled = !!message;
        }

        function refresh() {
            const params = new URLSearchParams();
            form.querySelectorAll('.trip-settle-input').forEach((input) => {
                if (input.value !== '') params.append(input.name, input.name === 'returned_at' ? input.value.replace('T', ' ') : input.value);
            });
            fetch(form.dataset.previewUrl + '?' + params.toString(), {headers: {'Accept': 'application/json'}})
                .then((response) => {
                    if (response.status === 422) {
                        return response.json().then((data) => { showError(data.message); return null; });
                    }
                    showError('');
                    return response.ok ? response.json() : null;
                })
                .then((data) => {
                    if (!data) return;
                    form.querySelectorAll('[data-settle]').forEach((cell) => {
                        const key = cell.dataset.settle;
                        cell.textContent = key === 'late_minutes' ? data[key] : money(data[key]);
                    });
                });
        }

        form.querySelectorAll('.trip-settle-input').forEach((input) => input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(refresh, 300);
        }));
        $('#tripCompleteModal').on('shown.bs.modal', refresh);
    })();
</script>
