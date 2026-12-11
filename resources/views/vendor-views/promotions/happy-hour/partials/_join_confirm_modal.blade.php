<div class="modal fade vpr-modal" id="happyHourJoinModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon" aria-hidden="true"><i class="tio-time"></i></span>
                <h4 class="modal-title">{{ translate('Join happy hour campaign') }}?</h4>
                <button type="button" class="close modal-header__close" data-dismiss="modal"
                        aria-label="{{ translate('Close') }}"><span class="tio-clear" aria-hidden="true"></span></button>
            </div>

            <div class="modal-body">
                <ul class="vpr-modal__list">
                    <li>{{ translate('The happy hour campaign will replace all other offers on eligible items') }}.</li>
                    @if($proMemberEnabled)
                        <li>{{ translate('Pro member discounts will stay for eligible customers') }}.</li>
                    @endif
                </ul>

                <div class="vpr-modal__cost">
                    <i class="tio-warning-outlined"></i>
                    <span>{{ translate('You will bear the full happy hour discount cost') }}.</span>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn--reset" data-dismiss="modal">
                    {{ translate('messages.Cancel') }}
                </button>
                <button type="button" class="btn btn--primary" id="happy_hour_join_confirm">
                    {{ translate('messages.Join') }}
                </button>
            </div>
        </div>
    </div>
</div>
