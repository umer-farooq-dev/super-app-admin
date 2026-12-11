{{-- Report filter sidebar: Rent type (driver / self driven). Reads and keeps `driven_by` in the query. --}}
<small class="text-cap mb-3">{{ translate('Rent type') }}</small>
<select name="driven_by" class="form-control js-select2-custom">
    <option value="all" {{ in_array(request('driven_by'), ['driver', 'self'], true) ? '' : 'selected' }}>{{ translate('All') }}</option>
    <option value="driver" {{ request('driven_by') === 'driver' ? 'selected' : '' }}>{{ translate('messages.driver_driven') }}</option>
    <option value="self" {{ request('driven_by') === 'self' ? 'selected' : '' }}>{{ translate('messages.self_driven') }}</option>
</select>

<hr class="my-4">
