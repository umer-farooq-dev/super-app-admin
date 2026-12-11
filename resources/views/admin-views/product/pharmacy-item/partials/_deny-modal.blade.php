<div class="modal fade" id="pharmacy-item-deny-modal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('admin.item.deny') }}" method="get" id="pharmacy-item-deny-form" data-ajax-form
                @if ($denyRedirect ?? null) data-ajax-redirect="{{ $denyRedirect }}" @else data-ajax-refresh="[data-ajax-region]" @endif
                data-ajax-close="#pharmacy-item-deny-modal" data-ajax-reset>
                <input type="hidden" name="id" id="pharmacy-item-deny-id">
                <div class="modal-header">
                    <h5 class="modal-title">{{ translate('messages.Deny Item Request') }}</h5>
                    <button type="button" class="close" data-dismiss="modal"><span aria-hidden="true" class="tio-clear"></span></button>
                </div>
                <div class="modal-body">
                    <label class="input-label" for="pharmacy-item-deny-note">{{ translate('messages.Reason') }}</label>
                    <textarea name="note" id="pharmacy-item-deny-note" rows="4" maxlength="1000" class="form-control"
                        placeholder="{{ translate('messages.Tell the store why this item was not approved') }}"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('messages.Cancel') }}</button>
                    <button type="submit" class="btn btn--danger">{{ translate('messages.Deny') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
