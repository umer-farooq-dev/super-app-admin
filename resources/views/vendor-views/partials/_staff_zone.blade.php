{{--
    The one zone a delivery man, serviceman or driver works in (plan decision #33, revised
    2026-10-18). There is no store or provider list: they take the orders, bookings or trips of
    every eligible store of their vendor that sits in this zone.

    $zones            active zones (id, name)
    $selected_zone_id the saved zone, or null on the add form
    $zone_hint        what the zone decides, for this kind of staff
    $label_class      optional: the host form's label class (default input-label)
    $required_class   optional: the host form's required-mark class
--}}
<div class="form-group mb-0">
    <label class="{{ $label_class ?? 'input-label' }}" for="staff-zone-id">
        {{ translate('messages.zone') }}
        <span class="{{ $required_class ?? 'input-label-secondary text--danger' }}">*</span>
    </label>
    <select name="zone_id" id="staff-zone-id" class="form-control js-select2-custom" required>
        <option value="" disabled {{ $selected_zone_id ? '' : 'selected' }}>{{ translate('messages.Select zone') }}</option>
        @foreach($zones as $zone)
            <option value="{{ $zone->id }}" {{ (int) $selected_zone_id === (int) $zone->id ? 'selected' : '' }}>{{ $zone->name }}</option>
        @endforeach
    </select>
    <div class="fs-12 text--muted mt-2">{{ $zone_hint }}</div>
</div>
