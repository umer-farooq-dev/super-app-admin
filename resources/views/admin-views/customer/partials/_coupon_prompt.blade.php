@pushOnce('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/customer-view.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/customer-view.css')) }}">
@endPushOnce
<div class="cvw-promo">
    <div class="cvw-promo__main">
        <span class="cvw-promo__icon"><i class="tio-ticket"></i></span>
        <p class="cvw-promo__text">{{ translate('Create a custom coupon for this customer to encourage more orders.') }}</p>
    </div>
    <a href="{{ $coupon_url }}" class="btn btn--primary">
        <i class="tio-add"></i>
        {{ translate('messages.Create coupon') }}
    </a>
</div>
