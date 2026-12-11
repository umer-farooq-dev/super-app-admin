{{-- Previous / Save & continue / Submit for the vehicle wizard. The form posts once, at the end. --}}
<div class="col-lg-12">
    <div class="btn--container justify-content-end mt-20">
        <button type="reset" id="reset_btn" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
        <button type="button" id="vehicle-step-prev" class="btn btn--reset min-w-120px d-none">{{ translate('messages.Previous') }}</button>
        <button type="button" id="vehicle-step-next" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('messages.Save & continue') }}</button>
        <button type="submit" id="vehicle-submit" class="btn btn--primary min-w-120px d-none"><i class="tio-checkmark-circle-outlined"></i> {{ translate('messages.Submit') }}</button>
    </div>
</div>
