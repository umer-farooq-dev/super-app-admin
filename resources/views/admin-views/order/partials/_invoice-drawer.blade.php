<div id="invoice-drawer" class="filter-drawer filter-drawer--wide ivd"
     aria-labelledby="invoice-drawer-title"
     data-invoice-src="{{ $ivd_src }}">
    <div class="card sidebar-card">
        <div class="card-header">
            <div class="fd-head">
                <span class="fd-head__icon"><i class="tio-receipt-outlined"></i></span>
                <span class="fd-head__text">
                    <span class="fd-head__title" id="invoice-drawer-title">
                        {{ translate('Invoice') }}<span class="ivd-id">#{{ $order['id'] }}</span>
                    </span>
                </span>
            </div>
            <a href="javascript:;" class="fd-close" role="button" aria-label="{{ translate('Close') }}">
                <i class="tio-clear"></i>
            </a>
        </div>
        <div class="ivd-body">
            <div class="ivd-loader" role="status">
                <span class="app-loader__spinner" aria-hidden="true"></span>
                <span class="sr-only">{{ translate('messages.loading') }}</span>
            </div>
            <iframe class="ivd-frame" title="{{ translate('Receipt preview') }}"></iframe>
        </div>
        <div class="ivd-foot">
            <button type="button" class="btn btn--reset" data-fd-close><i class="tio-clear"></i> {{ translate('Close') }}</button>
            <button type="button" class="btn btn--primary ivd-print"><i class="tio-print"></i> {{ translate('messages.Print invoice') }}</button>
        </div>
    </div>
</div>
