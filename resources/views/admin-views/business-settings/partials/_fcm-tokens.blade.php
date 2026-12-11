<div class="fcm-tokens">
    <span class="fcm-tokens__label">{{ translate('Placeholders') }}</span>
    <div class="fcm-tokens__list">
        @foreach ($tokens as $token => $token_label)
            <button type="button" class="fcm-token" data-token="{{ $token }}" title="{{ $token_label }}">
                <code>{{ $token }}</code>
                <span class="fcm-token__label">{{ $token_label }}</span>
            </button>
        @endforeach
    </div>
    <span class="fcm-tokens__hint">{{ translate('Click one to insert it where your cursor is.') }}</span>
</div>
