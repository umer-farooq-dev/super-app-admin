@php($message_text = fn ($message, $lang) => $message?->translations->first(fn ($t) => $t->locale == $lang && $t->key == $message->key)?->value)
@php($ride_tokens = ['{userName}' => translate('Customer name'), '{rideId}' => translate('Ride ID'), '{otp}' => translate('Ride verification code'), '{approximateAmount}' => translate('Estimated fare'), '{paidAmount}' => translate('Paid amount'), '{methodName}' => translate('Payment method'), '{tipsAmount}' => translate('Tip amount'), '{levelName}' => translate('Rider level'), '{referralRewardAmount}' => translate('Referral reward'), '{walletAmount}' => translate('Wallet amount'), '{withdrawNote}' => translate('Withdraw note')])
@php($ride_groups = [
    [
        'icon' => 'tio-user-outlined',
        'title' => translate('messages.Customer Notification'),
        'subtitle' => translate('Sent to the customer as their ride moves along.'),
        'user_type' => 'customer',
        'notifications' => NOTIFICATION_FOR_RIDE_SHARE_CUSTOMER,
    ],
    [
        'icon' => 'tio-car',
        'title' => translate('messages.Rider Notification'),
        'subtitle' => translate('Sent to the rider about ride requests, bids and tips.'),
        'user_type' => 'driver',
        'notifications' => NOTIFICATION_FOR_RIDE_SHARE_DRIVER,
    ],
    [
        'icon' => 'tio-verified',
        'title' => translate('messages.Rider Registration Notification'),
        'subtitle' => translate('Sent to the rider when their vehicle request is reviewed.'),
        'user_type' => 'driver_registration',
        'notifications' => NOTIFICATION_FOR_RIDE_SHARE_DRIVER_REGISTRATION,
    ],
    [
        'icon' => 'tio-notifications-on-outlined',
        'title' => translate('messages.Other Notification'),
        'subtitle' => translate('Reviews, rewards, levels and withdraw decisions.'),
        'user_type' => 'other',
        'notifications' => NOTIFICATION_FOR_RIDE_SHARE_OTHERS,
    ],
])

@foreach($language as $lang)
    <div class="col-12 {{ $lang != $defaultLang ? 'd-none' : '' }} lang_form" id="{{ $lang }}-form">
        <div class="row g-3">
            @foreach($ride_groups as $group)
                <div class="col-12">
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="{{ $group['icon'] }}"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ $group['title'] }}</h2>
                                <p class="tps-card__subtitle">{{ $group['subtitle'] }}</p>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            @include('admin-views.business-settings.partials._fcm-tokens', ['tokens' => $ride_tokens])
                            <div class="fcm-list">
                                @include('admin-views.business-settings.partials.notification-block', [
                                    'notifications' => $group['notifications'],
                                    'lang' => $lang,
                                    'user_type' => $group['user_type'],
                                    'notificationMessages' => $notificationMessages,
                                ])
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <input type="hidden" name="lang[]" value="{{ $lang }}">
        <input type="hidden" name="module_type" value="{{ $mod_type }}">
    </div>
@endforeach
