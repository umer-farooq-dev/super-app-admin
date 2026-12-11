{{--
    What a vendor sees when a gateway sends them back without a plan (QA Vendor-67).
    $notice comes ready to print from StoreSubscriptionService::paymentReturnNotice(): title,
    subtitle, reason, rows (label/value) and advice. Nothing here decides anything.

    Close only, on purpose -- there is nothing to confirm, and a "try again" button here would
    re-submit a payment the vendor has not reviewed. The header X and the footer button both just
    dismiss it.
--}}
<div class="modal fade sfa-modal sfa-modal--warning" id="payment-failed-modal" tabindex="-1" role="dialog"
     aria-modal="true" aria-labelledby="payment-failed-title">
    <div class="modal-dialog modal-dialog-centered sfa-modal__dialog" role="document">
        <div class="modal-content">
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon sfa-modal__icon" aria-hidden="true">
                    <i class="tio-warning-outlined"></i>
                </span>
                <div>
                    <h5 class="modal-title" id="payment-failed-title">{{ $notice['title'] }}</h5>
                    <p>{{ $notice['subtitle'] }}</p>
                </div>
                <button type="button" class="close modal-header__close" data-dismiss="modal"
                        aria-label="{{ translate('Close') }}">
                    <span aria-hidden="true" class="tio-clear"></span>
                </button>
            </div>
            <div class="modal-body sfa-modal__body">
                <p class="sfa-modal__message">{{ $notice['reason'] }}</p>
                @if($notice['rows'])
                    <div class="sfa-modal__kv">
                        @foreach($notice['rows'] as $row)
                            <div class="sfa-modal__row">
                                <span class="sfa-modal__label">{{ $row['label'] }}</span>
                                <span class="sfa-modal__value">{{ $row['value'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
                <p class="sfa-modal__advice">{{ $notice['advice'] }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--reset min-w-120" data-dismiss="modal">{{ translate('Close') }}</button>
            </div>
        </div>
    </div>
</div>

@push('script_2')
    <script>
        "use strict";
        $(function () {
            $('#payment-failed-modal').modal('show');

            // `flag` and `token` are one-shot. Taking them out of the address bar means a refresh
            // does not raise the same alert again. Only those two: `renew_now` lives in the same
            // query string and the page still needs it.
            const url = new URL(window.location.href);
            url.searchParams.delete('flag');
            url.searchParams.delete('token');
            window.history.replaceState(null, '', url.pathname + url.search + url.hash);
        });
    </script>
@endpush
