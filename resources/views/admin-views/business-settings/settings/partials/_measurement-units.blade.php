<div class="tps-card" id="measurement_units_section">
    <div class="tps-card__head">
        <span class="tps-card__brand"><i class="tio-ruler"></i></span>
        <div class="tps-card__titles">
            <h2 class="tps-card__title">{{ translate('Measurement units') }}</h2>
            <p class="tps-card__subtitle">{{ translate('The units every rate, coverage area, weight class and dimension class is read in. Changing one changes what those stored numbers mean.') }}</p>
        </div>
    </div>
    <div class="tps-card__body">
        <div class="row g-3">
            <div class="col-sm-6 col-md-4">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="distance_unit">{{ translate('Distance unit') }} <span class="tps-req">*</span></label>
                    <select name="distance_unit" id="distance_unit" class="form-control js-select2-custom">
                        <option value="km" {{ $distanceUnit === 'km' ? 'selected' : '' }}>{{ translate('messages.Kilometre') }} (km)</option>
                        <option value="mi" {{ $distanceUnit === 'mi' ? 'selected' : '' }}>{{ translate('messages.Mile') }} (mi)</option>
                    </select>
                </div>
            </div>
            <div class="col-sm-6 col-md-4">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="weight_unit">{{ translate('Weight unit') }} <span class="tps-req">*</span></label>
                    <select name="weight_unit" id="weight_unit" class="form-control js-select2-custom">
                        <option value="kg" {{ $weightUnit === 'kg' ? 'selected' : '' }}>{{ translate('messages.Kilogram') }} (kg)</option>
                        <option value="lb" {{ $weightUnit === 'lb' ? 'selected' : '' }}>{{ translate('messages.Pound') }} (lb)</option>
                    </select>
                </div>
            </div>
            <div class="col-sm-6 col-md-4">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="dimension_unit">{{ translate('Dimension unit') }} <span class="tps-req">*</span></label>
                    <select name="dimension_unit" id="dimension_unit" class="form-control js-select2-custom">
                        <option value="cm" {{ $dimensionUnit === 'cm' ? 'selected' : '' }}>{{ translate('messages.Centimetre') }} (cm)</option>
                        <option value="in" {{ $dimensionUnit === 'in' ? 'selected' : '' }}>{{ translate('messages.Inch') }} (in)</option>
                    </select>
                </div>
            </div>
            <div class="col-12">
                <div class="rule-hint mb-0">
                    <img src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" class="svg" alt="">
                    <span>{{ translate('Rates, coverage areas, weight classes and dimension classes are stored exactly as you typed them. Changing a unit changes what those numbers mean, not the numbers themselves.') }}</span>
                </div>
            </div>
        </div>
    </div>
</div>
