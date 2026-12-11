<div class="tps-drawer__body">
    <div class="tps-drawer__section">
        <div class="tps-field form-group mb-3">
            <label class="tps-field__label" for="zone_id">{{ translate('messages.Zone') }}
                <span class="tps-req">*</span>
            </label>
            <select name="zone_id" id="zone_id" class="form-control js-select2-custom"
                data-placeholder="{{ translate('messages.Select zone') }}">
                <option value="">{{ translate('messages.Select zone') }}</option>
                @foreach ($zones as $zone)
                    <option value="{{ $zone->id }}" {{ ($zipCode->zone_id ?? null) == $zone->id ? 'selected' : '' }}>
                        {{ $zone->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="tps-field form-group mb-0">
            <label class="tps-field__label" for="zip_code">{{ translate('Zip code') }}
                <span class="tps-req">*</span>
            </label>
            <input type="text" name="zip_code" id="zip_code" class="form-control h--45px" maxlength="20"
                placeholder="{{ translate('Type your zip code') }}" value="{{ $zipCode->zip_code ?? '' }}">
        </div>
    </div>
</div>

<div class="custom-offcanvas-footer tps-drawer__foot">
    <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
    <button type="submit" class="btn btn--primary"><i class="tio-checkmark-circle-outlined"></i> {{ $submitLabel }}</button>
</div>
