{{--
    Which of the vendor's providers this driver drives for (plan decision #33).

    A driver works in ONE zone, so the providers ticked have to share one (F1). The first tick
    decides: everything in another zone is disabled from that moment, and clearing the last tick
    opens the list again. VehicleDriverService::resolveAssignment() checks the same rule on the
    server -- this only saves the vendor from finding out after they submit.

    $assignable_stores  the vendor's approved Rental providers, each with id, name, zone_id
    $assigned_store_ids the ones already ticked (empty on the add form)
--}}
<div class="form-group mb-0" id="rd-store-assignment">
    <label class="input-label">
        {{ translate('messages.Providers this driver drives for') }}
        <span class="input-label-secondary text--danger">*</span>
    </label>

    @forelse($assignable_stores as $store)
        <div class="form-check rd-store-option">
            <input class="form-check-input rd-store-check" type="checkbox" name="store_ids[]"
                   value="{{ $store->id }}" id="rd-store-{{ $store->id }}"
                   data-zone="{{ $store->zone_id }}"
                   {{ in_array($store->id, $assigned_store_ids ?? []) ? 'checked' : '' }}>
            <label class="form-check-label" for="rd-store-{{ $store->id }}">{{ $store->name }}</label>
        </div>
    @empty
        <div class="text--muted fs-12">{{ translate('messages.No approved provider yet. Add a provider before adding a driver.') }}</div>
    @endforelse

    <div class="fs-12 text--muted mt-2">{{ translate('messages.A driver works in one zone, so only providers in the same zone can be selected together.') }}</div>
</div>

@once
    @push('script_2')
        <script>
            "use strict";
            (function () {
                const root = document.getElementById('rd-store-assignment');
                if (! root) return;

                const boxes = Array.prototype.slice.call(root.querySelectorAll('.rd-store-check'));

                // The zone of whatever is ticked, or null when nothing is.
                function chosenZone() {
                    const ticked = boxes.filter(function (b) { return b.checked; });

                    return ticked.length ? ticked[0].dataset.zone : null;
                }

                function apply() {
                    const zone = chosenZone();

                    boxes.forEach(function (box) {
                        const blocked = zone !== null && box.dataset.zone !== zone;
                        box.disabled = blocked && ! box.checked;
                        box.closest('.rd-store-option').classList.toggle('opacity-50', box.disabled);
                    });
                }

                boxes.forEach(function (box) { box.addEventListener('change', apply); });
                apply();
            })();
        </script>
    @endpush
@endonce
