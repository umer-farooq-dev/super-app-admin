<div class="tps-drawer__body">
    <div class="tps-drawer__section tps-drawer__panel">
        @if ($languages)
            <div class="js-nav-scroller hs-nav-scroller-horizontal">
                <ul class="nav nav-tabs mb-3 border-0">
                    <li class="nav-item">
                        <a class="nav-link lang_link active" href="#"
                            id="default-link">{{ translate('Default') }}</a>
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
                        {{ translate('Dimension name') }} ({{ translate('messages.Default') }})
                        <span class="tps-req">*</span>
                    </label>
                    <input type="text" name="name[]" id="name_default" class="form-control" maxlength="191"
                        placeholder="{{ translate('messages.Type the dimension name') }}"
                        value="{{ $dimension?->getRawOriginal('name') }}">
                </div>
                <input type="hidden" name="lang[]" value="default">
            </div>

            @foreach ($languages as $language)
                <div class="d-none lang_form" id="{{ $language['code'] }}-form">
                    <div class="tps-field form-group mb-0">
                        <label class="tps-field__label" for="name_{{ $language['code'] }}">
                            {{ translate('Dimension name') }} ({{ strtoupper($language['code']) }})
                        </label>
                        <input type="text" name="name[]" id="name_{{ $language['code'] }}"
                            class="form-control" maxlength="191"
                            placeholder="{{ translate('messages.Type the dimension name') }}"
                            value="{{ $translated[$language['code']]['name'] ?? '' }}">
                    </div>
                    <input type="hidden" name="lang[]" value="{{ $language['code'] }}">
                </div>
            @endforeach
        @else
            <div class="tps-field form-group mb-0">
                <label class="tps-field__label" for="name_default">{{ translate('Dimension name') }}
                    <span class="tps-req">*</span>
                </label>
                <input type="text" name="name[]" id="name_default" class="form-control" maxlength="191"
                    placeholder="{{ translate('messages.Type the dimension name') }}"
                    value="{{ $dimension?->getRawOriginal('name') }}">
            </div>
            <input type="hidden" name="lang[]" value="default">
        @endif
    </div>

    <div class="tps-drawer__section">
        <p class="tps-group__label">{{ translate('Maximum size') }}</p>
        <div class="tps-drawer__panel">
        <div class="row g-3">
            <div class="col-12">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="max_length">
                        {{ translate('messages.Max. Length') }}
                        <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                            data-original-title="{{ translate('messages.The longest parcel this class accepts. A parcel over it falls into the next class.') }}"><i
                                class="tio-info"></i></span>
                    </label>
                    <div class="input-group">
                        <input type="number" step="0.01" min="0" name="max_length" id="max_length"
                            class="form-control" placeholder="{{ translate('Ex') }}: 50"
                            value="{{ $dimension?->max_length }}">
                        <div class="input-group-append">
                            <span class="input-group-text">{{ $dimensionUnitLabel }}</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="max_height">
                        {{ translate('messages.Max. Height') }}
                        <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                            data-original-title="{{ translate('messages.The tallest parcel this class accepts. A parcel over it falls into the next class.') }}"><i
                                class="tio-info"></i></span>
                    </label>
                    <div class="input-group">
                        <input type="number" step="0.01" min="0" name="max_height" id="max_height"
                            class="form-control" placeholder="{{ translate('Ex') }}: 50"
                            value="{{ $dimension?->max_height }}">
                        <div class="input-group-append">
                            <span class="input-group-text">{{ $dimensionUnitLabel }}</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="max_width">
                        {{ translate('messages.Max. Width') }}
                        <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                            data-original-title="{{ translate('messages.The widest parcel this class accepts. A parcel over it falls into the next class.') }}"><i
                                class="tio-info"></i></span>
                    </label>
                    <div class="input-group">
                        <input type="number" step="0.01" min="0" name="max_width" id="max_width"
                            class="form-control" placeholder="{{ translate('Ex') }}: 50"
                            value="{{ $dimension?->max_width }}">
                        <div class="input-group-append">
                            <span class="input-group-text">{{ $dimensionUnitLabel }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        </div>
    </div>
</div>

<div class="custom-offcanvas-footer tps-drawer__foot">
    <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
    <button type="submit" class="btn btn--primary"><i class="tio-checkmark-circle-outlined"></i> {{ $submitLabel }}</button>
</div>
