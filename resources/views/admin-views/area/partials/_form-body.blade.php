@php
    $translated = [];
    foreach ($area->translations ?? [] as $translation) {
        $translated[$translation->locale][$translation->key] = $translation->value;
    }
@endphp

<div class="tps-drawer__body">
    <div class="tps-drawer__section">
        <div class="tps-field form-group mb-0">
            <label class="tps-field__label" for="zone_id">{{ translate('messages.Zone') }}
                <span class="tps-req">*</span>
            </label>
            <select name="zone_id" id="zone_id" class="form-control js-select2-custom"
                data-placeholder="{{ translate('Select zone') }}">
                <option value="">{{ translate('Select zone') }}</option>
                @foreach ($zones as $zone)
                    <option value="{{ $zone->id }}" {{ ($area->zone_id ?? null) == $zone->id ? 'selected' : '' }}>
                        {{ $zone->name }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="tps-drawer__section tps-drawer__panel">
        @if ($language)
            <div class="js-nav-scroller hs-nav-scroller-horizontal">
                <ul class="nav nav-tabs mb-3 border-0">
                    <li class="nav-item">
                        <a class="nav-link lang_link active" href="#"
                            id="default-link">{{ translate('Default') }}</a>
                    </li>
                    @foreach ($language as $lang)
                        <li class="nav-item">
                            <a class="nav-link lang_link" href="#"
                                id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="lang_form" id="default-form">
                <div class="tps-field form-group mb-3">
                    <label class="tps-field__label" for="name_default">
                        {{ translate('Area name') }} ({{ translate('messages.Default') }})
                        <span class="tps-req">*</span>
                    </label>
                    <input type="text" name="name[]" id="name_default" class="form-control h--45px" maxlength="191"
                        placeholder="{{ translate('messages.Type your business area name') }}"
                        value="{{ $area?->getRawOriginal('name') }}">
                </div>
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="display_name_default">
                        {{ translate('messages.Display name') }} ({{ translate('messages.Default') }})
                        <span class="tps-req">*</span>
                    </label>
                    <input type="text" name="display_name[]" id="display_name_default" class="form-control h--45px"
                        maxlength="191" placeholder="{{ translate('messages.Type area display name') }}"
                        value="{{ $area?->getRawOriginal('display_name') }}">
                </div>
                <input type="hidden" name="lang[]" value="default">
            </div>

            @foreach ($language as $lang)
                <div class="d-none lang_form" id="{{ $lang }}-form">
                    <div class="tps-field form-group mb-3">
                        <label class="tps-field__label" for="name_{{ $lang }}">
                            {{ translate('Area name') }} ({{ strtoupper($lang) }})
                        </label>
                        <input type="text" name="name[]" id="name_{{ $lang }}" class="form-control h--45px"
                            maxlength="191" placeholder="{{ translate('messages.Type your business area name') }}"
                            value="{{ $translated[$lang]['name'] ?? '' }}">
                    </div>
                    <div class="tps-field form-group mb-0">
                        <label class="tps-field__label" for="display_name_{{ $lang }}">
                            {{ translate('messages.Display name') }} ({{ strtoupper($lang) }})
                        </label>
                        <input type="text" name="display_name[]" id="display_name_{{ $lang }}"
                            class="form-control h--45px" maxlength="191"
                            placeholder="{{ translate('messages.Type area display name') }}"
                            value="{{ $translated[$lang]['display_name'] ?? '' }}">
                    </div>
                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                </div>
            @endforeach
        @else
            <div class="tps-field form-group mb-3">
                <label class="tps-field__label" for="name_default">{{ translate('Area name') }}
                    <span class="tps-req">*</span>
                </label>
                <input type="text" name="name[]" id="name_default" class="form-control h--45px" maxlength="191"
                    placeholder="{{ translate('messages.Type your business area name') }}"
                    value="{{ $area?->getRawOriginal('name') }}">
            </div>
            <div class="tps-field form-group mb-0">
                <label class="tps-field__label" for="display_name_default">{{ translate('messages.Display name') }}
                    <span class="tps-req">*</span>
                </label>
                <input type="text" name="display_name[]" id="display_name_default" class="form-control h--45px"
                    maxlength="191" placeholder="{{ translate('messages.Type area display name') }}"
                    value="{{ $area?->getRawOriginal('display_name') }}">
            </div>
            <input type="hidden" name="lang[]" value="default">
        @endif
    </div>
</div>

<div class="custom-offcanvas-footer tps-drawer__foot">
    <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
    <button type="submit" class="btn btn--primary"><i class="tio-checkmark-circle-outlined"></i> {{ $submitLabel }}</button>
</div>
