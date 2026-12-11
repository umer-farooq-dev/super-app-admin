@php($offline_tab_visible = \App\CentralLogics\Helpers::get_business_settings('offline_payment_status') || Request::is('admin/business-settings/offline-payment*'))

<div class="page-header">
    <h1 class="page-header-title">
        <i class="tio-credit-card-outlined"></i>
        <span>{{ translate('Payment Methods Setup') }}</span>
    </h1>
    <div class="js-nav-scroller hs-nav-scroller-horizontal">
        <ul class="nav nav-tabs tabs-inner border-0 nav--tabs nav--pills">
            <li class="nav-item">
                <a class="nav-link {{ Request::is('admin/business-settings/third-party/payment-method') ? 'active' : '' }}" href="{{ route('admin.business-settings.third-party.payment-method') }}">{{ translate('Digital payment') }}</a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ Request::is('admin/business-settings/third-party/payment-method-test') ? 'active' : '' }}" href="{{ route('admin.business-settings.third-party.payment-method-test') }}">{{ translate('Test payment gateways') }}</a>
            </li>
            @if ($offline_tab_visible)
                <li class="nav-item">
                    <a class="nav-link {{ Request::is('admin/business-settings/offline-payment*') ? 'active' : '' }}" href="{{ route('admin.business-settings.offline') }}">{{ translate('Offline payment') }}</a>
                </li>
            @endif
        </ul>
    </div>
</div>
