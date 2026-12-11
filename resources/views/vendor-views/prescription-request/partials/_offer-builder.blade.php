<div id="rx-offer-builder"
     data-medicines-url="{{ route('vendor.prescription-request.medicines', [$detail['id']]) }}"
     data-submit-url="{{ route('vendor.prescription-request.submit', [$detail['id']]) }}"
     data-label-stock="{{ translate('messages.Stock Qty') }}"
     data-label-alternatives="{{ translate('messages.Alternative Medicine') }}"
     data-label-others="{{ translate('messages.Others') }}"
     data-label-unavailable="{{ translate('messages.Unavailable Medicine') }}"
     data-label-type-name="{{ translate('messages.Type Medicine Name') }}"
     data-label-add-alternative="{{ translate('messages.Alternative Medicine') }}"
     data-label-no-result="{{ translate('messages.No medicine found') }}"
     data-label-duplicate="{{ translate('messages.This medicine is already added') }}"
     data-label-empty="{{ translate('messages.Add at least one available medicine or an alternative') }}">
    <div class="rx-panel mb-3">
        <h5 class="mb-3">{{ translate('messages.Add Available Medicine') }}</h5>
        <div class="rx-picker" data-picker="available">
            <input type="search" class="form-control rx-picker-input" placeholder="{{ translate('messages.Select Medicine') }}" autocomplete="off">
            <div class="rx-picker-results d-none"></div>
        </div>
        <div id="rx-available-list" class="mt-3"></div>
    </div>
    <div class="rx-panel">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">{{ translate('messages.Add Unavailable Medicine') }}</h5>
            <button type="button" class="btn btn--primary btn-sm" id="rx-add-unavailable"><i class="tio-add-circle"></i> {{ translate('messages.Add') }}</button>
        </div>
        <div id="rx-unavailable-list"></div>
    </div>
</div>
