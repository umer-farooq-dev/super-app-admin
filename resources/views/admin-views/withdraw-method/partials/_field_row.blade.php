@php($input_type = $field['input_type'] ?? '')
<div class="tps-repeat-row wm-field-row">
    <div class="row g-3">
        <div class="col-md-4">
            <div class="tps-field">
                <label class="tps-field__label" for="field_type_{{ $index }}">{{ translate('Input field type') }} <span class="tps-req">*</span></label>
                <select class="custom-select" name="field_type[{{ $index }}]" id="field_type_{{ $index }}" required>
                    <option value="" disabled {{ $input_type ? '' : 'selected' }}>{{ translate('Input field type') }}</option>
                    @foreach ($field_types as $type => $type_label)
                        <option value="{{ $type }}" {{ $input_type == $type ? 'selected' : '' }}>{{ $type_label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="col-md-4">
            <div class="tps-field">
                <label class="tps-field__label" for="field_name_{{ $index }}">{{ translate('messages.Field name') }} <span class="tps-req">*</span></label>
                <input type="text" class="form-control" name="field_name[{{ $index }}]" id="field_name_{{ $index }}"
                       placeholder="{{ translate('messages.Ex') . ': ' . translate('messages.Bank') }}"
                       value="{{ $field ? Str::title(str_replace('_', ' ', $field['input_name'])) : '' }}" required>
            </div>
        </div>
        <div class="col-md-4">
            <div class="tps-field">
                <label class="tps-field__label" for="placeholder_text_{{ $index }}">{{ translate('messages.Placeholder text') }} <span class="tps-req">*</span></label>
                <input type="text" class="form-control" name="placeholder_text[{{ $index }}]" id="placeholder_text_{{ $index }}"
                       placeholder="{{ translate('messages.Ex') }}: John Doe"
                       value="{{ $field['placeholder'] ?? '' }}" required>
            </div>
        </div>
    </div>
    <div class="tps-repeat-row__foot">
        <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input" value="1" name="is_required[{{ $index }}]" id="is_required_{{ $index }}"
                {{ !$field || !empty($field['is_required']) ? 'checked' : '' }}>
            <label class="custom-control-label" for="is_required_{{ $index }}">{{ translate('messages.Is required') }}</label>
        </div>
        <button type="button" class="btn action-btn action-btn--delete remove-field" title="{{ translate('messages.Delete') }}">
            <i class="tio-delete-outlined"></i>
        </button>
    </div>
</div>
