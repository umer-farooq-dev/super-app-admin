@php($is_on = $message?->status == 1)
@php($input_id = $row['field'] . '-' . $lang)
<div class="fcm-msg {{ $is_on ? '' : 'is-off' }}" data-field="{{ $row['field'] }}">
    <div class="fcm-msg__meta">
        <label class="fcm-msg__title" for="{{ $input_id }}">{{ $row['label'] }}</label>
        @if ($row['hint'] ?? false)
            <span class="fcm-msg__hint">{{ $row['hint'] }}</span>
        @endif
    </div>
    <textarea id="{{ $input_id }}" name="{{ $row['field'] }}[]" rows="2"
              class="form-control fcm-msg__input {{ $row['field'] }}"
              placeholder="{{ $row['placeholder'] ?? translate('Write your message') }}"
              @if ($lang == 'en' && ($row['required'] ?? false) && $is_on) required @endif>{{ $message_text($message, $lang) ?? (($row['fallback'] ?? true) || $lang == 'en' ? $message?->message : '') }}</textarea>
    <div class="fcm-msg__switch">
        <span class="fcm-state" aria-hidden="{{ $lang == 'en' ? 'true' : 'false' }}">
            <span class="fcm-state__on">{{ translate('on') }}</span>
            <span class="fcm-state__off">{{ translate('off') }}</span>
        </span>
        @if ($lang == 'en')
            <label class="toggle-switch mb-0" for="{{ $row['status'] }}">
                <input type="checkbox"
                       id="{{ $row['status'] }}"
                       name="{{ $row['status'] }}"
                       value="1"
                       data-id="{{ $row['status'] }}"
                       data-type="toggle"
                       data-textarea-name="{{ $row['field'] }}"
                       data-image-on="{{ asset('/public/assets/admin/img/modal/' . ($row['images'][0] ?? 'pending-order-on') . '.png') }}"
                       data-image-off="{{ asset('/public/assets/admin/img/modal/' . ($row['images'][1] ?? 'pending-order-off') . '.png') }}"
                       data-title-on="{{ translate('Turn on notification') }}: <strong>{{ $row['label'] }}</strong>"
                       data-title-off="{{ translate('Turn off notification') }}: <strong>{{ $row['label'] }}</strong>"
                       data-text-on="<p>{{ translate('Customers will get this push notification when the event happens.') }}</p>"
                       data-text-off="<p>{{ translate('Customers will not get this push notification. Its text is kept.') }}</p>"
                       class="status toggle-switch-input dynamic-checkbox-toggle fcm-msg__toggle {{ ($row['required'] ?? false) ? 'add-required-attribute' : '' }}"
                       aria-label="{{ $row['label'] }}"
                       @checked($is_on)>
                <span class="toggle-switch-label">
                    <span class="toggle-switch-indicator"></span>
                </span>
            </label>
        @endif
    </div>
</div>
