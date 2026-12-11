<div class="modal fade" id="pharmacy-item-delete-modal">
    <div class="modal-dialog status-warning-modal">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">
                    <span aria-hidden="true" class="tio-clear"></span>
                </button>
            </div>
            <div class="modal-body pb-5 pt-0">
                <div class="max-349 mx-auto mb-20">
                    <div class="text-center">
                        <img class="mb-20" src="{{ asset('public/assets/admin/img/modal/delete-icon.png') }}" alt="">
                        <h5 class="modal-title mb-3">{{ translate('messages.Are you sure to delete this item?') }}</h5>
                    </div>
                    <div class="text-center">
                        <p>{{ translate('messages.Once you delete this item, it will be removed from every store that sells it.') }}</p>
                    </div>
                    <div class="btn--container justify-content-center">
                        <button type="button" class="btn btn--reset min-w-120px"
                            data-dismiss="modal">{{ translate('messages.No') }}</button>
                        <button type="button" id="pharmacy-item-delete-confirm" class="btn btn--danger min-w-120px"
                            data-ajax-target=""
                            data-ajax-refresh="[data-ajax-region]"
                            data-ajax-close="#pharmacy-item-delete-modal"
                            @if ($followRedirect ?? false) data-ajax-follow-redirect @endif>{{ translate('messages.Delete') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
