{{-- Image rules the vehicle form scripts check before upload (vehicle-image-rules.js): the same values
     VehicleFormInput validates on the server. --}}
@use('Modules\Rental\Support\VehicleFormInput')
<div id="vehicle-image-rules" class="d-none"
     data-formats="{{ IMAGE_FORMAT_FOR_VALIDATION }}"
     data-max-size="{{ VehicleFormInput::IMAGE_MAX_MB }}"
     data-type-error="{{ translate('messages.Image must be in format') . ': ' . IMAGE_FORMAT }}"
     data-size-error="{{ translate('messages.Image must be less than') . ' ' . VehicleFormInput::IMAGE_MAX_MB . 'mb' }}"
     data-document-max-size="{{ MAX_FILE_SIZE }}"
     data-document-size-error="{{ translate('messages.File size must be less than') . ' ' . MAX_FILE_SIZE . 'MB' }}"></div>
