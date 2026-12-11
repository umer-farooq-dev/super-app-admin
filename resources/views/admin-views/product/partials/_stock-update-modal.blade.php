<div class="modal fade update-quantity-modal" id="update-quantity" tabindex="-1" role="dialog" aria-labelledby="update-quantity-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable stk-dialog" role="document">
        <div class="modal-content stk">
            <form action="{{ $action ?? route('admin.item.stock-update') }}" method="post" class="stk-form"
                  @if ($ajax ?? false) data-ajax-form data-ajax-close="#update-quantity" data-ajax-refresh="[data-ajax-region]" @endif>
                @csrf
                <div class="modal-header stk__head">
                    <span class="stk__icon" aria-hidden="true"><i class="tio-archive"></i></span>
                    <div class="stk__heading">
                        <h2 class="stk__title" id="update-quantity-title">{{ translate('Update stock') }}</h2>
                        <p class="stk__desc">{{ translate('Set how many units are available to sell.') }}</p>
                    </div>
                    <button type="button" class="close stk__close" data-dismiss="modal" aria-label="{{ translate('messages.Close') }}">
                        <span class="tio-clear" aria-hidden="true"></span>
                    </button>
                </div>
                <div class="modal-body stk__body rest-part">
                    <div class="stk-loading"><span class="spinner-border text--primary" role="status"></span></div>
                </div>
                <div class="modal-footer stk__foot">
                    <button type="reset" data-dismiss="modal" class="btn btn--reset"><i class="tio-clear-circle-outlined"></i> {{ translate('messages.Cancel') }}</button>
                    <button type="submit" class="btn btn--primary"><i class="tio-save"></i> {{ translate('Update stock') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
