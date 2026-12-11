@php
    $details = [
        'no_response' => translate('No answer from the gateway'),
        'rejected' => translate('SSLCommerz rejected the store ID or store password.'),
        'store_inactive' => translate('The store is inactive on SSLCommerz.'),
        'stripe_published_key' => translate('The published key is not a Stripe publishable key.'),
        'test_key_in_live' => translate('A test key is saved while the gateway is in live mode, so customers cannot really pay.'),
        'live_key_in_test' => translate('A live key is saved while the gateway is in test mode, so test payments charge real money.'),
    ];
@endphp

<ul class="tps-check-list" id="payment-test-results">
    @forelse ($gateways as $gateway)
        @include('admin-views.business-settings.partials._check-row', [
            'name' => payment_method_label($gateway['gateway']),
            'check' => isset($gateway['state']) ? $gateway : null,
            'info' => ($gateway['state'] ?? null) === 'manual'
                ? translate('This gateway has no safe credential check. Make a small test payment to confirm it.')
                : implode(' · ', [
                    $gateway['mode'] === 'live' ? translate('Live mode') : translate('Test mode'),
                    $gateway['active'] ? translate('messages.Active') : translate('messages.Inactive'),
                ]),
        ])
    @empty
        <li class="text-muted fs-12">{{ translate('No payment gateway credentials are saved yet.') }}</li>
    @endforelse
</ul>
