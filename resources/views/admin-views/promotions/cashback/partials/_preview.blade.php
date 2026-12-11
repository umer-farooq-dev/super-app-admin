@php
    $zeroMoney = \App\CentralLogics\Helpers::format_currency(0);
@endphp

<div class="cbk-aside" id="cashback_preview">
    <div class="tps-card">
        <div class="tps-card__head">
            <span class="tps-card__brand"><i class="tio-calculator"></i></span>
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('What the customer gets') }}</h2>
                <p class="tps-card__subtitle">{{ translate('An order of exactly the minimum purchase.') }}</p>
            </div>
        </div>
        <div class="tps-card__body">
            <div class="cbk-sum__hero">
                <span class="cbk-sum__hero-label">{{ translate('Cashback to wallet') }}</span>
                <span class="cbk-sum__hero-value" id="preview_cashback">{{ $zeroMoney }}</span>
            </div>
            <div class="cbk-sum__rows">
                <div class="cbk-sum__row">
                    <span class="cbk-sum__label">{{ translate('Order total') }}</span>
                    <span class="cbk-sum__value" id="preview_order">{{ $zeroMoney }}</span>
                </div>
                <div class="cbk-sum__row">
                    <span class="cbk-sum__label">{{ translate('Uses per customer') }}</span>
                    <span class="cbk-sum__value" id="preview_uses">0</span>
                </div>
                <div class="cbk-sum__row">
                    <span class="cbk-sum__label">{{ translate('Most one customer can earn') }}</span>
                    <span class="cbk-sum__value" id="preview_most">{{ $zeroMoney }}</span>
                </div>
            </div>
            <small class="tps-field__hint d-none" id="preview_cap"></small>
        </div>
    </div>

    <div class="tps-note tps-note--info mt-3">
        <i class="tio-info-outined"></i>
        <p>{{ translate('When several offers match an order, the customer gets the biggest one. Offers never stack.') }}</p>
    </div>
</div>
