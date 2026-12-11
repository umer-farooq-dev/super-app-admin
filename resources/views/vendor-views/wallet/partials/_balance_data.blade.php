@php
    $wallet_earning = round($wallet->total_earning - ($wallet->total_withdrawn + $wallet->pending_withdraw), 8);
    $adjust_able = ($wallet->balance > 0 && $wallet->collected_cash > 0)
        || ($wallet->collected_cash != 0 && $wallet_earning > 0);
    $digital_payment = $digital_payment['status'];
    $col_size = $adjust_able
        || ($disbursement_type == 'manual' && $wallet->balance > 0)
        || $wallet->balance < 0
        || ($wallet->collected_cash > 0 && $min_amount_to_pay_store <= $wallet->collected_cash);
    $balance_card_merged = $wallet->balance > 0 && $wallet->balance == $wallet_earning;
@endphp

@php
    $wallet_action_wide = $balance_card_merged || $col_size;
    $wallet_kpis_class = !$balance_card_merged && $col_size ? '' : ' mdb-kpis--three';
    $wallet_positive = $wallet->balance > 0;
@endphp

<div class="mdb-kpis{{ $wallet_kpis_class }}">
    <div class="mdb-kpi mdb-tone--orange">
        <span class="mdb-kpi__top">
            <span class="mdb-kpi__icon"><i class="tio-money"></i></span>
        </span>
        <span class="mdb-kpi__label">
            {{ translate('Cash in hand') }}
            <i class="tio-info-outined" data-toggle="tooltip" data-placement="right"
               title="{{ translate('The total amount you\'ve received from the customer in cash (cash on delivery)') }}"></i>
        </span>
        <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($wallet->collected_cash) }}</span>
    </div>

    @if(!$balance_card_merged)
        <div class="mdb-kpi mdb-tone--green">
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="tio-wallet-outlined"></i></span>
            </span>
            <span class="mdb-kpi__label">{{ translate('Withdrawable balance') }}</span>
            <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($wallet->balance > 0 ? $wallet->balance : 0) }}</span>
        </div>
    @endif

    {{-- mdb-kpi--split, not mdb-kpi--action: the buttons move under the amount when the card is too narrow for both. --}}
    <div class="mdb-kpi mdb-tone--{{ $wallet_positive ? 'teal' : 'red' }}{{ $wallet_action_wide ? ' mdb-kpi--wide mdb-kpi--split' : '' }}">
        <div class="mdb-kpi__main">
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="{{ $wallet_positive ? 'tio-money-vs' : 'tio-receipt-outlined' }}"></i></span>
            </span>
            <span class="mdb-kpi__text">
                @if ($wallet_positive)
                    <span class="mdb-kpi__label">
                        @if ($wallet->balance == $wallet_earning)
                            {{ translate('Withdrawable balance') }}
                        @else
                            {{ translate('messages.balance') }} <small>{{ translate('Unadjusted') }}</small>
                        @endif
                    </span>
                    <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency(abs($wallet_earning)) }}</span>
                @else
                    <span class="mdb-kpi__label">{{ translate('Payable balance') }}</span>
                    <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency(abs($wallet->collected_cash)) }}</span>
                @endif
            </span>
        </div>

        @if ($wallet->balance > 0 && $wallet->balance > $wallet->collected_cash)
            <div class="mdb-kpi__actions">
                @if ($adjust_able)
                    <a class="btn btn--primary d-flex gap-1 align-items-center text-nowrap" href="javascript:" data-toggle="modal" data-target="#Adjust_wallet">
                        {{ translate('messages.Adjust with wallet') }}
                        <i class="tio-info-outined" data-toggle="tooltip" data-placement="top"
                           title="{{ translate('Adjust the withdrawable balance & unadjusted balance with your wallet (cash in hand) or click \'request withdraw\'') }}"></i>
                    </a>
                @endif

                @if ($disbursement_type == 'manual')
                    <a href="javascript:"
                       @if (count($withdrawal_methods) !== 0)
                           class="btn btn--primary d-flex gap-1 align-items-center text-nowrap"
                           data-toggle="modal" data-target="#balance-modal"
                       @else
                           class="btn btn--primary d-flex gap-1 align-items-center text-nowrap withdrawal-methods-disable"
                           data-message="{{ translate('Withdraw methods are not available') }}"
                       @endif
                    >
                        {{ translate('messages.Request withdraw') }}
                        <i class="tio-info-outined" data-toggle="tooltip" data-placement="top"
                           title="{{ translate('As you have more \'withdrawable balance\' than \'cash in hand\', you need to request for withdrawal from admin') }}"></i>
                    </a>
                @endif
            </div>
        @elseif ($wallet->balance < 0 || ($wallet->collected_cash > 0 && $wallet->collected_cash > $wallet->balance))
            <div class="mdb-kpi__actions">
                @if ($adjust_able)
                    <a class="btn btn--primary d-flex gap-1 align-items-center text-nowrap" href="javascript:" data-toggle="modal" data-target="#Adjust_wallet">
                        {{ translate('messages.Adjust with wallet') }}
                        <i class="tio-info-outined" data-toggle="tooltip" data-placement="top"
                           title="{{ translate('As you have more \'cash in hand\' than \'withdrawable balance,\' you need to pay the admin') }}"></i>
                    </a>
                @endif

                @if ($min_amount_to_pay_store <= $wallet->collected_cash)
                    <a href="javascript:"
                       @if ($digital_payment != 1)
                           class="btn btn--secondary d-flex gap-1 align-items-center text-nowrap payment-warning"
                       @else
                           class="btn btn--primary d-flex gap-1 align-items-center text-nowrap"
                           data-toggle="modal" data-target="#payment_model"
                       @endif
                    >
                        {{ translate('messages.Pay now') }}
                        <i class="tio-info-outined" data-toggle="tooltip" data-placement="top"
                           title="{{ translate('Adjust the payable & withdrawable balance with your wallet (cash in hand) or click \'pay now\'.') }}"></i>
                    </a>
                @endif
            </div>
        @endif
    </div>
</div>

<div class="mdb-kpis mdb-kpis--three mt-3">
    @foreach ([
        ['label' => translate('messages.Pending withdraw'), 'icon' => 'tio-time', 'tone' => 'amber', 'value' => $wallet->pending_withdraw],
        ['label' => translate('Total withdrawn'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'blue', 'value' => $wallet->total_withdrawn],
        ['label' => translate('messages.Total earning'), 'icon' => 'tio-chart-bar-4', 'tone' => 'violet', 'value' => $wallet->total_earning],
    ] as $card)
        <div class="mdb-kpi mdb-tone--{{ $card['tone'] }}">
            <span class="mdb-kpi__top">
                <span class="mdb-kpi__icon"><i class="{{ $card['icon'] }}"></i></span>
            </span>
            <span class="mdb-kpi__label">{{ $card['label'] }}</span>
            <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($card['value']) }}</span>
        </div>
    @endforeach
</div>

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/vendor-wallet-modals.css') }}">
@endpush
@php($withdraw_max = max(0, $wallet->balance))

<div class="modal fade vwm" id="balance-modal" tabindex="-1" role="dialog" aria-labelledby="withdraw-request-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon" aria-hidden="true"><i class="tio-money-vs"></i></span>
                <div>
                    <h5 class="modal-title" id="withdraw-request-title">{{ translate('Withdraw request') }}</h5>
                    <p>{{ translate('Withdrawable balance') }}: {{ \App\CentralLogics\Helpers::format_currency($withdraw_max) }}</p>
                </div>
                <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                    <span class="tio-clear" aria-hidden="true"></span>
                </button>
            </div>

            <form id="withdraw_form" action="{{ route('vendor.wallet.withdraw-request') }}" method="post">
                @csrf
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label" for="withdraw_method">{{ translate('Withdraw method') }} <span class="text-danger">*</span></label>
                        <select class="form-control" id="withdraw_method" name="withdraw_method" required
                                data-url="{{ route('vendor.wallet.method-list') }}">
                            <option value="" selected disabled>{{ translate('Select withdraw method') }}</option>
                            @foreach($withdrawal_methods as $item)
                                <option value="{{ $item['id'] }}">{{ $item['method_name'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="vwm-fields" id="method-filed__div"></div>

                    <div class="form-group mb-0">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label mb-0" for="withdraw_amount">{{ translate('Withdraw amount') }} <span class="text-danger">*</span></label>
                            <button type="button" class="vwm-max" data-amount="{{ $withdraw_max }}">{{ translate('Withdraw all') }}</button>
                        </div>
                        <div class="vwm-amount">
                            <span class="vwm-amount__symbol">{{ \App\CentralLogics\Helpers::currency_symbol() }}</span>
                            <input type="number" name="amount" id="withdraw_amount" step="0.01" required
                                   value="{{ $withdraw_max }}" min="1" max="{{ $withdraw_max }}"
                                   class="form-control">
                        </div>
                        <small class="vwm-hint">{{ translate('Max') }}: {{ \App\CentralLogics\Helpers::format_currency($withdraw_max) }}</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('messages.Cancel') }}</button>
                    <button type="submit" id="submit_button" class="btn btn--primary vwm-submit"><i class="tio-send"></i> {{ translate('Send request') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if ($adjust_able)
    @include('vendor-views.wallet.partials._adjust_wallet_modal', ['wallet' => $wallet])
@endif

<div class="modal fade" id="exampleModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"  aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon" aria-hidden="true"><i class="tio-document-text-outlined"></i></span>
                <h5 class="modal-title" id="exampleModalLabel">{{translate('messages.Note')}}:  </h5>
                <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="Close"><span class="tio-clear" aria-hidden="true"></span></button>

            </div>
            <div class="modal-body">

                <div class="form-group">
                    <p  id="hiddenValue"> </p>
                </div>
            </div>
            <div class="modal-footer">
                <button id="reset_btn" type="reset" data-dismiss="modal" class="btn btn-secondary" ><i class="tio-clear"></i> {{ translate('Close') }} </button>
            </div>
        </div>
    </div>
</div>
<div class="row mt-3">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header">

                <ul class="nav nav-tabs page-header-tabs pb-2">
                    <li class="nav-item">
                        <a class="nav-link {{ $is_wallet_index ?'active':''}}"  href="{{ route('vendor.wallet.index') }}">{{translate('Withdraw request')}}</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link  {{$is_wallet_payment_list ?'active':''}}" href="{{route('vendor.wallet.wallet_payment_list')}}"  aria-disabled="true">{{translate('messages.Payment history')}}</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link  {{$is_wallet_disbursement ?'active':''}}" href="{{route('vendor.wallet.getDisbursementList')}}"  aria-disabled="true">{{translate('Next payouts')}}</a>
                    </li>
                </ul>

            </div>
