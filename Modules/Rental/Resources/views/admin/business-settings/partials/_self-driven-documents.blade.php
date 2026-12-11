{{-- Self-driven customer documents and the deposit request processing time on Business Settings → Rental Booking Setup, under the self-driven trip types. --}}
@php use Modules\Rental\Support\RentalCustomerDocuments; @endphp
<div class="col-md-4">
    <div class="tps-field form-group mb-0">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2 rental-field-head" style="height: 26px;">
            <span class="tps-field__label mb-0">
                {{ translate('messages.Customer driving license') }}
                <span data-toggle="tooltip" data-placement="right"
                      data-original-title="{{ translate('messages.When on, customers must upload a driving license to book a self driven trip.') }}">
                    <i class="tio-info text-muted"></i>
                </span>
            </span>
        </div>
        <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control mb-0">
            <span class="pr-1 d-flex align-items-center switch--label">
                <span class="line--limit-1">{{ translate('messages.Status') }}</span>
            </span>
            <input type="hidden" name="documents[driving_license]" value="0">
            <input type="checkbox" class="toggle-switch-input" value="1" name="documents[driving_license]"
                   id="documents_driving_license" {{ $documents['driving_license'] ? 'checked' : '' }}>
            <span class="toggle-switch-label text">
                <span class="toggle-switch-indicator"></span>
            </span>
        </label>
    </div>
</div>
<div class="col-md-4">
    <div class="tps-field form-group mb-0">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2 rental-field-head" style="height: 26px;">
            <label class="tps-field__label mb-0" for="documents_identity_status">
                {{ translate('messages.Customer identity') }}
                <span data-toggle="tooltip" data-placement="right"
                      data-original-title="{{ translate('messages.The identity documents a customer may upload to book a self driven trip.') }}">
                    <i class="tio-info text-muted"></i>
                </span>
            </label>
            <label class="toggle-switch toggle-switch-sm mb-0" for="documents_identity_status">
                <input type="hidden" name="documents[identity][status]" value="0">
                <input type="checkbox" class="toggle-switch-input rental-identity-status" value="1"
                       name="documents[identity][status]" id="documents_identity_status"
                       {{ $documents['identity']['status'] ? 'checked' : '' }}>
                <span class="toggle-switch-label">
                    <span class="toggle-switch-indicator"></span>
                </span>
            </label>
        </div>
        {{-- Wrapper without d-flex: its !important display would beat the inline style and slideUp/toggle. --}}
        <div class="rental-identity-box" @unless ($documents['identity']['status']) style="display: none;" @endunless>
            <div class="form-control h--45px d-flex align-items-center px-3">
                <div class="row g-2 flex-grow-1">
                    @foreach (RentalCustomerDocuments::IDENTITY_TYPES as $document)
                        <div class="col-6">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input rental-identity-type" id="documents_identity_{{ $document }}"
                                       name="documents[identity][types][]" value="{{ $document }}"
                                       {{ in_array($document, $documents['identity']['types'], true) ? 'checked' : '' }}>
                                <label class="custom-control-label" for="documents_identity_{{ $document }}">{{ RentalCustomerDocuments::label($document) }}</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
<div class="col-md-4">
    <div class="tps-field form-group mb-0">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2 rental-field-head" style="height: 26px;">
            <label class="tps-field__label mb-0" for="deposit_processing_days">
                {{ translate('messages.Security deposit request processing time') }}
                <span data-toggle="tooltip" data-placement="right"
                      data-original-title="{{ translate('messages.Shown to the customer after a deposit request: it may take up to this long. It does not approve anything by itself.') }}">
                    <i class="tio-info text-muted"></i>
                </span>
            </label>
        </div>
        <div class="input-group">
            <input type="number" min="1" max="{{ ($depositProcessingTime['unit'] ?? 'day') === 'hour' ? 8760 : 365 }}" step="1" class="form-control h--45px" id="deposit_processing_days"
                   name="deposit_processing_days" value="{{ $depositProcessingTime['value'] ?? '' }}" placeholder="{{ translate('Ex: 2') }}">
            <div class="input-group-append">
                <select name="deposit_processing_unit" class="custom-select h--45px" id="deposit_processing_unit"
                        onchange="document.getElementById('deposit_processing_days').max = this.value === 'hour' ? 8760 : 365">
                    <option value="day" {{ ($depositProcessingTime['unit'] ?? 'day') === 'day' ? 'selected' : '' }}>{{ translate('messages.Day') }}</option>
                    <option value="hour" {{ ($depositProcessingTime['unit'] ?? 'day') === 'hour' ? 'selected' : '' }}>{{ translate('messages.Hour') }}</option>
                </select>
            </div>
        </div>
    </div>
</div>
