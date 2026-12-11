<div class="tps-card tps-card--sticky-foot">
    <div class="tps-card__body">
        @if ($languages)
            <div class="js-nav-scroller hs-nav-scroller-horizontal">
                <ul class="nav nav-tabs mb-3 border-0">
                    <li class="nav-item">
                        <a class="nav-link lang_link active" href="#"
                            id="default-link">{{ translate('messages.Default') }}</a>
                    </li>
                    @foreach ($languages as $language)
                        <li class="nav-item">
                            <a class="nav-link lang_link" href="#"
                                id="{{ $language['code'] }}-link">{{ $language['label'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-3">
            <div class="col-md-4">
                @if ($languages)
                    <div class="lang_form" id="default-form">
                        <div class="tps-field form-group mb-0">
                            <label class="tps-field__label" for="type_default">
                                {{ translate('Vehicle type') }} ({{ translate('messages.Default') }})
                                <span class="tps-req">*</span>
                            </label>
                            <input type="text" name="type[]" id="type_default" class="form-control"
                                maxlength="191" placeholder="{{ translate('Ex: bike') }}"
                                value="{{ old('type.0', $vehicle?->getRawOriginal('type')) }}">
                        </div>
                        <input type="hidden" name="lang[]" value="default">
                    </div>

                    @foreach ($languages as $language)
                        <div class="d-none lang_form" id="{{ $language['code'] }}-form">
                            <div class="tps-field form-group mb-0">
                                <label class="tps-field__label" for="type_{{ $language['code'] }}">
                                    {{ translate('Vehicle type') }} ({{ strtoupper($language['code']) }})
                                </label>
                                <input type="text" name="type[]" id="type_{{ $language['code'] }}"
                                    class="form-control" maxlength="191"
                                    placeholder="{{ translate('Ex: bike') }}"
                                    value="{{ $translated[$language['code']]['type'] ?? '' }}">
                            </div>
                            <input type="hidden" name="lang[]" value="{{ $language['code'] }}">
                        </div>
                    @endforeach
                @else
                    <div class="tps-field form-group mb-0">
                        <label class="tps-field__label" for="type_default">
                            {{ translate('Vehicle type') }} <span class="tps-req">*</span>
                        </label>
                        <input type="text" name="type[]" id="type_default" class="form-control"
                            maxlength="191" placeholder="{{ translate('Ex: bike') }}"
                            value="{{ old('type.0', $vehicle?->getRawOriginal('type')) }}">
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                @endif
            </div>

            <div class="col-md-4">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="starting_coverage_area">
                        {{ translate('messages.Minimum Coverage Area') }}({{ $distanceUnitLabel }})
                        <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                            data-original-title="{{ translate('messages.The shortest delivery distance this vehicle category is used for. Bands may overlap each other.') }}"><i
                                class="tio-info"></i></span>
                    </label>
                    <input type="number" step="0.01" min="0" name="starting_coverage_area"
                        id="starting_coverage_area" class="form-control"
                        placeholder="{{ translate('Ex') }}: 0"
                        value="{{ old('starting_coverage_area', $vehicle?->starting_coverage_area) }}">
                </div>
            </div>

            <div class="col-md-4">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="maximum_coverage_area">
                        {{ translate('messages.Maximum Coverage Area') }}({{ $distanceUnitLabel }})
                        <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                            data-original-title="{{ translate('messages.The farthest delivery distance this vehicle category is used for. Must be greater than the minimum.') }}"><i
                                class="tio-info"></i></span>
                    </label>
                    <input type="number" step="0.01" min="0" name="maximum_coverage_area"
                        id="maximum_coverage_area" class="form-control"
                        placeholder="{{ translate('Ex') }}: 10"
                        value="{{ old('maximum_coverage_area', $vehicle?->maximum_coverage_area) }}">
                </div>
            </div>

            <div class="col-md-4">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="max_weight">
                        {{ translate('messages.Max. Weight') }}
                        <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                            data-original-title="{{ translate('messages.The heaviest load a vehicle in this category is trusted with.') }}"><i
                                class="tio-info"></i></span>
                    </label>
                    <div class="input-group">
                        <input type="number" step="0.01" min="0" name="max_weight" id="max_weight"
                            class="form-control" placeholder="{{ translate('Ex') }}: 50"
                            value="{{ old('max_weight', $vehicle?->max_weight) }}">
                        <div class="input-group-append">
                            <span class="input-group-text">{{ $weightUnitLabel }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="dimension_ids">
                        {{ translate('Dimension connect') }}
                        @if (count($dimensions))
                            <span class="tps-req">*</span>
                        @endif
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                            data-original-title="{{ translate('messages.The package size classes a vehicle in this category can carry.') }}"><i
                                class="tio-info"></i></span>
                    </label>
                    <select name="dimension_ids[]" id="dimension_ids" class="form-control js-select2-custom" multiple
                        data-hs-select2-options='@json(["placeholder" => translate('Choose dimension'), "closeOnSelect" => false], JSON_HEX_APOS)'>
                        @foreach ($dimensions as $dimension)
                            <option value="{{ $dimension->id }}"
                                {{ in_array($dimension->id, $selectedDimensionIds) ? 'selected' : '' }}>
                                {{ $dimension->name }}</option>
                        @endforeach
                    </select>
                    @if (!count($dimensions))
                        <div class="rule-hint mt-2">
                            <img src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" class="svg" alt="">
                            <span>{{ translate('messages.No dimension has been set up yet.') }}
                                <a href="{{ route('admin.business-settings.zone.dimension.list') }}">{{ translate('Add one from dimension setup.') }}</a></span>
                        </div>
                    @endif
                </div>
            </div>
        </div>

    </div>
    <div class="tps-card__foot">
        <a href="{{ route('admin.business-settings.zone.vehicle-category.list') }}"
            class="btn btn--reset min-w-120px"><i class="tio-clear"></i> {{ translate('messages.Cancel') }}</a>
        <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-checkmark-circle-outlined"></i> {{ translate('messages.Submit') }}</button>
    </div>
</div>
