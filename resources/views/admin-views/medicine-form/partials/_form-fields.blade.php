<div class="medicine-form-fields">
    @if ($languages)
        <ul class="nav nav-tabs mb-3 border-0">
            <li class="nav-item">
                <a class="nav-link lang_link active" href="#"
                    id="default-link{{ $suffix }}">{{ translate('messages.Default') }}</a>
            </li>
            @foreach ($languages as $language)
                <li class="nav-item">
                    <a class="nav-link lang_link" href="#"
                        id="{{ $language['code'] }}-link{{ $suffix }}">{{ $language['label'] }}</a>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="lang_form" id="default-form{{ $suffix }}">
        <div class="tps-field">
            <div class="error-wrapper">
                <label class="tps-field__label" for="medicine_form_name_default{{ $suffix }}">
                    {{ translate('Medicine Form Name') }} ({{ translate('messages.Default') }})
                    <span class="tps-req" data-toggle="tooltip" data-placement="right"
                          data-original-title="{{ translate('messages.Required.') }}">*</span>
                </label>
                <input type="text" name="name[]" id="medicine_form_name_default{{ $suffix }}"
                    class="form-control medicine-form-input" maxlength="100"
                    placeholder="{{ translate('messages.Ex') }}: {{ translate('Tablet') }}"
                    value="{{ $medicineForm?->getRawOriginal('name') }}" required>
            </div>
        </div>
        <input type="hidden" name="lang[]" value="default">
    </div>

    @foreach ($languages as $language)
        <div class="d-none lang_form" id="{{ $language['code'] }}-form{{ $suffix }}">
            <div class="tps-field">
                <label class="tps-field__label" for="medicine_form_name_{{ $language['code'] }}{{ $suffix }}">
                    {{ translate('Medicine Form Name') }} ({{ strtoupper($language['code']) }})
                    <span class="tps-opt">{{ translate('Optional') }}</span>
                </label>
                <input type="text" name="name[]" id="medicine_form_name_{{ $language['code'] }}{{ $suffix }}"
                    class="form-control medicine-form-input" maxlength="100"
                    placeholder="{{ translate('messages.Ex') }}: {{ translate('Tablet') }}"
                    value="{{ $translated[$language['code']]['name'] ?? '' }}">
                <small class="tps-field__hint">
                    {{ translate('messages.Leave it empty to fall back to the default name.') }}
                </small>
            </div>
            <input type="hidden" name="lang[]" value="{{ $language['code'] }}">
        </div>
    @endforeach

    <div class="d-flex flex-wrap align-items-center mt-3">
        <small class="tps-field__hint mr-2 mt-0">{{ translate('Examples') }}:</small>
        @foreach ($suggestions as $suggestion)
            <button type="button" class="badge badge-soft-primary border-0 text-capitalize medicine-form-suggestion mr-1 mb-1"
                data-value="{{ translate($suggestion) }}">{{ translate($suggestion) }}</button>
        @endforeach
    </div>
</div>
