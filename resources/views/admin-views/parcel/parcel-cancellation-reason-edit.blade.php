@php($translations = [])
@foreach ($reason->translations as $translation)
    @php($translations[$translation->locale][$translation->key] = $translation->value)
@endforeach

<form action="{{ route('admin.parcel.cancellationReasonUpdate', [$reason->id]) }}" method="post"
    class="tps tps-drawer custom-validation">
    @csrf
    @method('put')

    <div class="custom-offcanvas-header tps-drawer__head">
        <span class="tps-card__brand"><i class="tio-chat-outlined"></i></span>
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ translate('Edit reason') }}</h3>
        </div>
        <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('Close') }}">
            <i class="tio-clear"></i>
        </button>
    </div>

    <div class="tps-drawer__body">
        <div class="tps-drawer__section">
            @if ($language)
                <ul class="nav nav-tabs mb-3 border-0">
                    <li class="nav-item">
                        <a class="nav-link lang_link active" href="#"
                            id="default-link_edit">{{ translate('Default') }}</a>
                    </li>
                    @foreach ($language as $lang)
                        <li class="nav-item">
                            <a class="nav-link lang_link" href="#"
                                id="{{ $lang }}-link_edit">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="lang_form default-form" id="default-form_edit">
                <div class="tps-field">
                    <div class="error-wrapper">
                        <label class="tps-field__label" for="edit_default_reason">
                            {{ translate('Parcel cancellation reason') }} ({{ translate('Default') }})
                            <span class="tps-req">*</span>
                        </label>
                        <textarea rows="2" name="reason[]" id="edit_default_reason" data-target="#edit-char-count" maxlength="150"
                            class="form-control char-counter" placeholder="{{ translate('Type the reason') }}" required>{{ $reason?->getRawOriginal('reason') }}</textarea>
                    </div>
                    <small id="edit-char-count" class="tps-field__hint text-right d-block"></small>
                </div>
                <input type="hidden" name="lang[]" value="default">
            </div>

            @if ($language)
                @foreach ($language as $lang)
                    <div class="d-none lang_form" id="{{ $lang }}-form_edit">
                        <div class="tps-field">
                            <label class="tps-field__label" for="edit_{{ $lang }}_reason">
                                {{ translate('Parcel cancellation reason') }} ({{ strtoupper($lang) }})
                                <span class="tps-opt">{{ translate('Optional') }}</span>
                            </label>
                            <textarea rows="2" name="reason[]" id="edit_{{ $lang }}_reason" data-target="#edit-char-count-{{ $lang }}"
                                maxlength="150" class="form-control char-counter" placeholder="{{ translate('Type the reason') }}">{{ $translations[$lang]['reason'] ?? '' }}</textarea>
                            <small id="edit-char-count-{{ $lang }}" class="tps-field__hint text-right d-block"></small>
                        </div>
                        <input type="hidden" name="lang[]" value="{{ $lang }}">
                    </div>
                @endforeach
            @endif
        </div>

        <div class="tps-drawer__section">
            <div class="tps-field">
                <label class="tps-field__label" for="edit_cancellation_type">
                    {{ translate('Cancellation type') }}
                    <span class="tps-req">*</span>
                </label>
                <select name="cancellation_type" id="edit_cancellation_type" class="custom-select" required>
                    <option value="before_pickup" {{ $reason?->cancellation_type == 'before_pickup' ? 'selected' : '' }}>
                        {{ translate('Before pickup') }}</option>
                    <option value="after_pickup" {{ $reason?->cancellation_type == 'after_pickup' ? 'selected' : '' }}>
                        {{ translate('After pickup') }}</option>
                </select>
            </div>

            <div class="tps-field">
                <label class="tps-field__label" for="edit_user_type">
                    {{ translate('User type') }}
                    <span class="tps-req">*</span>
                </label>
                <select name="user_type" id="edit_user_type" class="custom-select" required>
                    <option value="customer" {{ $reason?->user_type == 'customer' ? 'selected' : '' }}>
                        {{ translate('Customer') }}</option>
                    <option value="deliveryman" {{ $reason?->user_type == 'deliveryman' ? 'selected' : '' }}>
                        {{ translate('Deliveryman') }}</option>
                </select>
            </div>
        </div>
    </div>

    <div class="custom-offcanvas-footer tps-drawer__foot">
        <button type="button" class="btn btn--reset offcanvas-close"><i class="tio-clear-circle-outlined"></i>
            {{ translate('Cancel') }}</button>
        <button type="submit" class="btn btn--primary"><i class="tio-save"></i> {{ translate('Update') }}</button>
    </div>
</form>
