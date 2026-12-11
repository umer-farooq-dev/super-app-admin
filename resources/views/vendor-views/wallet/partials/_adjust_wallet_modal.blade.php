@php($adjust_earning = round($wallet->total_earning - ($wallet->total_withdrawn + $wallet->pending_withdraw), 8))
@php($adjust_amount = round($wallet->collected_cash - $adjust_earning, 8) > 0 ? $adjust_earning : $wallet->collected_cash)
@php($adjust_cash_after = max(0, $wallet->collected_cash - $adjust_amount))
@php($adjust_earning_after = max(0, $adjust_earning - $adjust_amount))

<div class="modal fade vwm" id="Adjust_wallet" tabindex="-1" role="dialog" aria-labelledby="adjust-wallet-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon" aria-hidden="true"><i class="tio-wallet-outlined"></i></span>
                <div>
                    <h5 class="modal-title" id="adjust-wallet-title">{{ translate('Adjust wallet') }}</h5>
                    <p>{{ translate('This will adjust the collected cash on your earning') }}</p>
                </div>
                <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="{{ translate('Close') }}"><span class="tio-clear" aria-hidden="true"></span></button>
            </div>
            <form action="{{ route('vendor.wallet.make_wallet_adjustment') }}" method="POST" class="vwm-adjust-form">
                @csrf
                <div class="modal-body">
                    <div class="vwm-pair">
                        <div class="vwm-pair__item">
                            <span class="vwm-pair__label"><i class="tio-money" aria-hidden="true"></i> {{ translate('Cash in hand') }}</span>
                            <span class="vwm-pair__value">{{ \App\CentralLogics\Helpers::format_currency($wallet->collected_cash) }}</span>
                        </div>
                        <span class="vwm-pair__op" aria-hidden="true"><i class="tio-swap-horizontal"></i></span>
                        <div class="vwm-pair__item">
                            <span class="vwm-pair__label"><i class="tio-wallet-outlined" aria-hidden="true"></i> {{ translate('Earning') }}</span>
                            <span class="vwm-pair__value">{{ \App\CentralLogics\Helpers::format_currency(max(0, $adjust_earning)) }}</span>
                        </div>
                    </div>

                    <div class="vwm-total">
                        <span>{{ translate('Amount to adjust') }}</span>
                        <strong>{{ \App\CentralLogics\Helpers::format_currency(max(0, $adjust_amount)) }}</strong>
                    </div>

                    <div class="vwm-after">
                        <span class="vwm-after__title">{{ translate('After adjustment') }}</span>
                        <div class="vwm-after__row">
                            <span>{{ translate('Cash in hand') }}</span>
                            <span>{{ \App\CentralLogics\Helpers::format_currency($adjust_cash_after) }}</span>
                        </div>
                        <div class="vwm-after__row">
                            <span>{{ translate('Withdrawable balance') }}</span>
                            <span>{{ \App\CentralLogics\Helpers::format_currency($adjust_earning_after) }}</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('messages.Cancel') }}</button>
                    <button type="submit" class="btn btn--primary vwm-submit"><i class="tio-checkmark-circle-outlined"></i> {{ translate('Adjust now') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
