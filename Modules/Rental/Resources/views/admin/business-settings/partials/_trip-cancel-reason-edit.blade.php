{{-- Edit drawer for a trip cancellation reason; the Order tab's _order-cancel-reason-edit with rental user types. --}}
@php
    use Modules\Rental\Entities\TripCancelReason;
    $language = getWebConfig('language');
@endphp
<form action="{{ route('admin.business-settings.rental.trip-cancel-reasons.update', [$reason->id]) }}" method="post" class="d-flex flex-column h-100">
    @csrf
    @method('put')
    <div>
        <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
            <h3 class="mb-0">{{ translate('messages.Trip cancellation reason') }} {{ translate('Update') }}</h3>
            <button type="button" class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary offcanvas-close fz-15px p-0" aria-label="Close">&times;</button>
        </div>
        <div class="custom-offcanvas-body p-20">
            <div class="bg--secondary rounded p-20 mb-20">
                @if ($language)
                    <ul class="nav nav-tabs tabs-inner nav--tabs mb-4 border-bottom">
                        <li class="nav-item">
                            <a class="nav-link lang_link active" href="#" id="default-link_edit">{{ translate('Default') }}</a>
                        </li>
                        @foreach ($language as $lang)
                            <li class="nav-item">
                                <a class="nav-link lang_link" href="#" id="{{ $lang }}-link_edit">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="form-group lang_form" id="default-form_edit">
                    <label class="input-label" for="edit_trip_reason">{{ translate('messages.Trip cancellation reason') }} ({{ translate('Default') }})</label>
                    <input id="edit_trip_reason" class="form-control" name="reason[]" maxlength="255" value="{{ $reason->getRawOriginal('reason') }}" type="text">
                </div>
                <input type="hidden" name="lang[]" value="default">

                @foreach ($language ?? [] as $lang)
                    @php($translated = $reason->translations->first(fn ($t) => $t->locale === $lang && $t->key === 'reason'))
                    <div class="form-group d-none lang_form" id="{{ $lang }}-form_edit">
                        <label class="input-label" for="edit_trip_reason{{ $lang }}">{{ translate('messages.Trip cancellation reason') }} ({{ strtoupper($lang) }})</label>
                        <input id="edit_trip_reason{{ $lang }}" class="form-control" name="reason[]" maxlength="255" value="{{ $translated?->value }}" type="text"
                               placeholder="{{ translate('Ex') . ': ' . translate('messages.Change of plans') }}">
                    </div>
                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                @endforeach

                <div class="form-group mb-0">
                    <label class="input-label" for="edit_trip_reason_user_type">{{ translate('User type') }}</label>
                    <select name="user_type" id="edit_trip_reason_user_type" class="form-control h--45px" required>
                        @foreach (TripCancelReason::USER_TYPES as $userType)
                            <option value="{{ $userType }}" {{ $reason->user_type === $userType ? 'selected' : '' }}>{{ TripCancelReason::userTypeLabel($userType) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>
    <div class="align-items-center bg-white bottom-0 d-flex gap-3 justify-content-center mt-auto offcanvas-footer p-3 position-sticky">
        <button type="button" class="btn w-100 btn--secondary offcanvas-close h--40px"><i class="tio-clear-circle-outlined"></i> {{ translate('Cancel') }}</button>
        <button type="submit" class="btn w-100 btn--primary h--40px"><i class="tio-save"></i> {{ translate('Update') }}</button>
    </div>
</form>
