@php($hasOtherModules = !empty(array_diff($selectedModuleIds, $parcelModuleIds)))
@php($hasParcelModule = !empty(array_intersect($selectedModuleIds, $parcelModuleIds)))

<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-file-text-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Basic information') }}</h2>
                <p class="tps-card__subtitle">{{ translate('messages.Configure the basic details of the ETA configuration rule.') }}</p>
            </div>
        </div>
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

                    <div class="lang_form" id="default-form">
                        <div class="tps-field form-group mb-0">
                            <label class="tps-field__label" for="name_default">
                                {{ translate('ETA name') }} ({{ translate('messages.Default') }})
                                <span class="tps-req">*</span>
                                <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                    data-original-title="{{ translate('messages.A label for your own reference. It identifies this configuration in the ETA list and is never shown to customers.') }}"><i
                                        class="tio-info"></i></span>
                            </label>
                            <input type="text" name="name[]" id="name_default" class="form-control" maxlength="100"
                                placeholder="{{ translate('messages.Type your ETA configuration name') }}"
                                value="{{ old('name.0', $configuration?->getRawOriginal('name')) }}">
                        </div>
                        <input type="hidden" name="lang[]" value="default">
                    </div>

                    @foreach ($languages as $language)
                        <div class="d-none lang_form" id="{{ $language['code'] }}-form">
                            <div class="tps-field form-group mb-0">
                                <label class="tps-field__label" for="name_{{ $language['code'] }}">
                                    {{ translate('ETA name') }} ({{ strtoupper($language['code']) }})
                                    <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                        data-original-title="{{ translate('messages.A label for your own reference. It identifies this configuration in the ETA list and is never shown to customers.') }}"><i
                                            class="tio-info"></i></span>
                                </label>
                                <input type="text" name="name[]" id="name_{{ $language['code'] }}"
                                    class="form-control" maxlength="100"
                                    placeholder="{{ translate('messages.Type your ETA configuration name') }}"
                                    value="{{ $translated[$language['code']]['name'] ?? '' }}">
                            </div>
                            <input type="hidden" name="lang[]" value="{{ $language['code'] }}">
                        </div>
                    @endforeach
                @else
                    <div class="tps-field form-group mb-0">
                        <label class="tps-field__label" for="name_default">
                            {{ translate('ETA name') }} <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                data-original-title="{{ translate('messages.A label for your own reference. It identifies this configuration in the ETA list and is never shown to customers.') }}"><i
                                    class="tio-info"></i></span>
                        </label>
                        <input type="text" name="name[]" id="name_default" class="form-control" maxlength="100"
                            placeholder="{{ translate('messages.Type your ETA configuration name') }}"
                            value="{{ old('name.0', $configuration?->getRawOriginal('name')) }}">
                    </div>
                    <input type="hidden" name="lang[]" value="default">
                @endif
        </div>
    </div>
</div>

<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-poi-outlined"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Zone & module setup') }}</h2>
                <p class="tps-card__subtitle">{{ translate('messages.Choose where this ETA configuration will be applied.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="tps-field__label" for="zone_id">{{ translate('Choose zone') }}
                            <span class="tps-req">*</span>
                        </label>
                        <select name="zone_id" id="zone_id" class="form-control js-select2-custom">
                            @foreach ($zones as $zone)
                                <option value="{{ $zone->id }}" {{ $selectedZoneId == $zone->id ? 'selected' : '' }}>
                                    {{ $zone->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="tps-field__label" for="module_ids">{{ translate('Choose module') }}
                            <span class="tps-req">*</span>
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                data-original-title="{{ translate('messages.The modules this estimate covers in the chosen zone. A zone and module pair can hold only one ETA configuration.') }}"><i
                                    class="tio-info"></i></span>
                        </label>
                        <select name="module_ids[]" id="module_ids" class="form-control js-select2-custom" multiple
                            data-hs-select2-options='@json(["placeholder" => translate('Choose module'), "closeOnSelect" => false], JSON_HEX_APOS)'>
                            @foreach ($modules as $module)
                                <option value="{{ $module->id }}" data-module-type="{{ $module->module_type }}"
                                    {{ in_array($module->id, $selectedModuleIds) ? 'selected' : '' }}>
                                    {{ $module->module_name }}</option>
                            @endforeach
                        </select>
                        <div id="modules-all-configured" class="rule-hint mt-2 {{ count($modules) ? 'd-none' : '' }}">
                            <img src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" class="svg" alt="">
                            <span>{{ $modulesEmptyMessage }}</span>
                        </div>
                    </div>
                </div>

                <div class="rule-hint mt-3">
                    <img src="{{ asset('public/assets/admin/img/svg/bulb.svg') }}" class="svg" alt="">
                    <span>{{ translate('Only one ETA configuration is allowed for each zone and module combination.') }}</span>
                </div>
        </div>
    </div>
</div>

<div class="col-12 {{ $hasOtherModules ? '' : 'd-none' }}" id="other-eta-section">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-time"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('ETA calculation method for other module') }}</h2>
                <p class="tps-card__subtitle">{{ translate('messages.Choose how the estimated delivery time (ETA) will be calculated.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">

            <div class="mb-20">
                <label class="tps-field__label">
                    {{ translate('ETA method') }} <span class="tps-req">*</span>
                    <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                        data-original-title="{{ translate('Distance based takes the travel time from the map and widens it by the range gap. Fixed delivery time uses the time range the store itself quotes.') }}"><i class="tio-info"></i></span>
                </label>

                <div class="rule-method-grid rule-method-grid--two">
                    @foreach ($methodCards as $value => $card)
                        <label class="rule-method {{ $selectedMethod === $value ? 'is-selected' : '' }}">
                            <span class="rule-method__head">
                                <input type="radio" name="calculation_method" value="{{ $value }}"
                                    class="form-check-input eta-method-input"
                                    {{ $selectedMethod === $value ? 'checked' : '' }}>
                                <span class="rule-method__title">{{ $card['title'] }}</span>
                            </span>
                            <span class="rule-method__hint">{{ $card['hint'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

                <div class="row g-3">
                    @foreach ($timings as $timing)
                        <div class="eta-time-col {{ $timingColumnClass }}">
                            <label class="tps-field__label" for="{{ $timing['name'] }}">
                                {{ $timing['label'] }} <span class="tps-req">*</span>
                                <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                    data-original-title="{{ $timing['tooltip'] }}"><i class="tio-info"></i></span>
                            </label>
                            <div class="input-group eta-minute-input">
                                <input type="number" step="1" min="0" name="{{ $timing['name'] }}"
                                    id="{{ $timing['name'] }}" class="form-control"
                                    placeholder="{{ translate('Ex') }}: 50" value="{{ $timing['value'] }}">
                                <div class="input-group-append">
                                    <span class="input-group-text">{{ translate('messages.Min') }}</span>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <div class="col-md-6 eta-time-col {{ $isDistanceMethod ? '' : 'd-none' }}" id="time-gap-wrapper">
                        <label class="tps-field__label" for="time_gap">
                            {{ translate('ETA range gap') }} ({{ translate('messages.Min') }})
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                data-original-title="{{ translate('messages.How much longer the maximum estimate runs than the minimum, so the customer is shown a range rather than a single time.') }}"><i
                                    class="tio-info"></i></span>
                        </label>
                        <div class="input-group eta-minute-input">
                            <input type="number" step="1" min="0" name="time_gap" id="time_gap" class="form-control"
                                placeholder="{{ translate('Ex') }}: 5" value="{{ $timeGap }}">
                            <div class="input-group-append">
                                <span class="input-group-text">{{ translate('messages.Min') }}</span>
                            </div>
                        </div>
                        <div class="eta-preview">
                            {{ translate('messages.Time will show like this') }}
                            <strong id="eta-preview-range"></strong>
                        </div>
                    </div>
                </div>

                <div class="rule-note mt-3 {{ $isDistanceMethod ? '' : 'd-none' }}" id="eta-map-note">
                    <i class="tio-info-outined"></i>
                    <span>
                        {{ translate('messages.Google Maps API is required for distance-based ETA calculation. Configure your Google Maps API in') }}
                        <a href="{{ $mapSetupUrl }}">{{ translate('Google Maps setup') }}</a>.
                    </span>
                </div>
        </div>
    </div>
</div>

<div class="col-12 {{ $hasParcelModule ? '' : 'd-none' }}" id="parcel-eta-section">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-bike"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('ETA calculation method for parcel') }}</h2>
                <p class="tps-card__subtitle">{{ translate('messages.Set how the ETA will be calculated. This calculate the ETA using the travel time from Google Maps, then add the configured transit buffer times.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
                <div class="row g-3">
                    @foreach ($parcelTimings as $timing)
                        <div class="col-md-4">
                            <label class="tps-field__label" for="{{ $timing['name'] }}">
                                {{ $timing['label'] }} <span class="tps-req">*</span>
                                <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                    data-original-title="{{ $timing['tooltip'] }}"><i class="tio-info"></i></span>
                            </label>
                            <div class="input-group eta-minute-input">
                                <input type="number" step="1" min="0" name="{{ $timing['name'] }}"
                                    id="{{ $timing['name'] }}" class="form-control"
                                    placeholder="{{ translate('Ex') }}: 50" value="{{ $timing['value'] }}">
                                <div class="input-group-append">
                                    <span class="input-group-text">{{ translate('messages.Min') }}</span>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <div class="col-md-4">
                        <label class="tps-field__label" for="parcel_time_gap">
                            {{ translate('ETA range gap') }} ({{ translate('messages.Min') }})
                            <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                                data-original-title="{{ translate('messages.How much longer the maximum estimate runs than the minimum, so the customer is shown a range rather than a single time.') }}"><i
                                    class="tio-info"></i></span>
                        </label>
                        <div class="input-group eta-minute-input">
                            <input type="number" step="1" min="0" name="parcel_time_gap" id="parcel_time_gap"
                                class="form-control" placeholder="{{ translate('Ex') }}: 5" value="{{ $parcelTimeGap }}">
                            <div class="input-group-append">
                                <span class="input-group-text">{{ translate('messages.Min') }}</span>
                            </div>
                        </div>
                        <div class="eta-preview">
                            {{ translate('messages.Time will show like this') }}
                            <strong id="parcel-eta-preview-range"></strong>
                        </div>
                    </div>
                </div>

                <div class="rule-note mt-3 {{ $isDistanceMethod ? 'd-none' : '' }}" id="parcel-eta-map-note">
                    <i class="tio-info-outined"></i>
                    <span>
                        {{ translate('messages.Google Maps API is required for distance-based ETA calculation. Configure your Google Maps API in') }}
                        <a href="{{ $mapSetupUrl }}">{{ translate('Google Maps setup') }}</a>.
                    </span>
                </div>
        </div>
    </div>
</div>

<div class="col-12 tps-actions--sticky">
    <div class="tps-card">
        <div class="tps-card__foot">
            <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
        </div>
    </div>
</div>
