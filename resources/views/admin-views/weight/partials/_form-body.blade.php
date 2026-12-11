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
                        {{ translate('Weight name') }} ({{ translate('messages.Default') }})
                        <span class="tps-req">*</span>
                    </label>
                    <input type="text" name="name[]" id="name_default" class="form-control" maxlength="191"
                        placeholder="{{ translate('messages.Type the weight name') }}"
                        value="{{ $weight?->getRawOriginal('name') }}">
                </div>
                <input type="hidden" name="lang[]" value="default">
            </div>

            @foreach ($languages as $language)
                <div class="d-none lang_form" id="{{ $language['code'] }}-form">
                    <div class="tps-field form-group mb-0">
                        <label class="tps-field__label" for="name_{{ $language['code'] }}">
                            {{ translate('Weight name') }} ({{ strtoupper($language['code']) }})
                        </label>
                        <input type="text" name="name[]" id="name_{{ $language['code'] }}"
                            class="form-control" maxlength="191"
                            placeholder="{{ translate('messages.Type the weight name') }}"
                            value="{{ $translated[$language['code']]['name'] ?? '' }}">
                    </div>
                    <input type="hidden" name="lang[]" value="{{ $language['code'] }}">
                </div>
            @endforeach
        @else
            <div class="tps-field form-group mb-0">
                <label class="tps-field__label" for="name_default">{{ translate('Weight name') }}
                    <span class="tps-req">*</span>
                </label>
                <input type="text" name="name[]" id="name_default" class="form-control" maxlength="191"
                    placeholder="{{ translate('messages.Type the weight name') }}"
                    value="{{ $weight?->getRawOriginal('name') }}">
            </div>
            <input type="hidden" name="lang[]" value="default">
        @endif
    </div>

    <div class="tps-drawer__section">
        <p class="tps-group__label">{{ translate('Weight range') }}</p>
        <div class="tps-drawer__panel">
        <div class="row g-3">
            <div class="col-6">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="from_weight">
                        {{ translate('messages.From') }}
                        <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                            data-original-title="{{ translate('messages.The lightest parcel this class covers. The range starts here and includes this weight.') }}"><i
                                class="tio-info"></i></span>
                    </label>
                    <div class="input-group">
                        <input type="number" step="0.01" min="0" name="from_weight" id="from_weight"
                            class="form-control" placeholder="{{ translate('Ex') }}: 50"
                            value="{{ $weight?->from_weight }}">
                        <div class="input-group-append">
                            <span class="input-group-text">{{ $weightUnitLabel }}</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6">
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="to_weight">
                        {{ translate('messages.To') }}
                        <span class="tps-req">*</span>
                        <span class="input-label-secondary" data-toggle="tooltip" data-placement="right"
                            data-original-title="{{ translate('messages.The heaviest parcel this class covers. A parcel above it falls into the next class.') }}"><i
                                class="tio-info"></i></span>
                    </label>
                    <div class="input-group">
                        <input type="number" step="0.01" min="0" name="to_weight" id="to_weight"
                            class="form-control" placeholder="{{ translate('Ex') }}: 50"
                            value="{{ $weight?->to_weight }}">
                        <div class="input-group-append">
                            <span class="input-group-text">{{ $weightUnitLabel }}</span>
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
