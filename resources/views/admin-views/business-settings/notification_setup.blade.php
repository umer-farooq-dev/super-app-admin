@extends('layouts.admin.app')

@section('title', translate('messages.Notification Channels'))
@section('notification_setup_type')
active
@endsection
@section('notification_setup')
active
@endsection

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/notification-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/notification-setup.css')) }}">
@endpush

@php($groups = [
    'registration' => translate('registration'),
    'orders' => translate('Orders'),
    'requests' => translate('Requests'),
    'account' => translate('Account'),
    'wallet' => translate('Wallet'),
    'rewards' => translate('Rewards'),
    'items' => translate('Items'),
    'promotions' => translate('Promotions'),
    'advertisements' => translate('Advertisements'),
    'subscription' => translate('Subscription'),
    'other' => translate('Other'),
])
@php($topics = [
    'forget_password' => ['group' => 'account', 'title' => translate('Password reset'), 'hint' => translate('When an admin asks to reset their password.')],
    'store_self_registration' => ['group' => 'registration', 'title' => translate('Store sign-up'), 'hint' => translate('When a store registers through the website or app.')],
    'deliveryman_self_registration' => ['group' => 'registration', 'title' => translate('Deliveryman sign-up'), 'hint' => translate('When a deliveryman registers through the app.')],
    'campaign_join_request' => ['group' => 'requests', 'title' => translate('Campaign join request'), 'hint' => translate('When a store asks to join a campaign.')],
    'withdraw_request' => ['group' => 'requests', 'title' => translate('Store withdrawal request'), 'hint' => translate('When a store asks to withdraw its earnings.')],
    'dm_withdraw_request' => ['group' => 'requests', 'title' => translate('Deliveryman withdrawal request'), 'hint' => translate('When a deliveryman asks to withdraw their earnings.')],
    'order_refund_request' => ['group' => 'requests', 'title' => translate('Refund request'), 'hint' => translate('When a customer asks for a refund on an order.')],
    'advertisement_add' => ['group' => 'advertisements', 'title' => translate('New advertisement request'), 'hint' => translate('When a store submits an advertisement for review.')],
    'advertisement_update' => ['group' => 'advertisements', 'title' => translate('Advertisement edited'), 'hint' => translate('When a store changes an advertisement it submitted.')],

    'store_registration' => ['group' => 'registration', 'title' => translate('Registration received'), 'hint' => translate('When a store finishes signing up.')],
    'store_registration_approval' => ['group' => 'registration', 'title' => translate('Registration approved'), 'hint' => translate('When the admin approves a store\'s registration.')],
    'store_registration_deny' => ['group' => 'registration', 'title' => translate('Registration rejected'), 'hint' => translate('When the admin rejects a store\'s registration.')],
    'store_order_notification' => ['group' => 'orders', 'title' => translate('Order updates'), 'hint' => translate('New orders and every change to their status.')],
    'store_account_block' => ['group' => 'account', 'title' => translate('Account blocked'), 'hint' => translate('When the admin blocks a store\'s account.')],
    'store_account_unblock' => ['group' => 'account', 'title' => translate('Account unblocked'), 'hint' => translate('When the admin restores a store\'s access.')],
    'store_withdraw_approve' => ['group' => 'wallet', 'title' => translate('Withdrawal approved'), 'hint' => translate('When the admin approves a store\'s withdrawal request.')],
    'store_withdraw_rejaction' => ['group' => 'wallet', 'title' => translate('Withdrawal rejected'), 'hint' => translate('When the admin rejects a store\'s withdrawal request.')],
    'store_product_approve' => ['group' => 'items', 'title' => translate('Item approved'), 'hint' => translate('When the admin approves an item a store submitted for review.')],
    'store_product_reject' => ['group' => 'items', 'title' => translate('Item rejected'), 'hint' => translate('When the admin rejects an item a store submitted for review.')],
    'store_campaign_join_request' => ['group' => 'promotions', 'title' => translate('Campaign join request'), 'hint' => translate('When a store sends a request to join a campaign.')],
    'store_campaign_join_approval' => ['group' => 'promotions', 'title' => translate('Campaign request approved'), 'hint' => translate('When the admin accepts a store\'s request to join a campaign.')],
    'store_campaign_join_rejaction' => ['group' => 'promotions', 'title' => translate('Campaign request rejected'), 'hint' => translate('When the admin turns down a store\'s request to join a campaign.')],
    'store_bogo_offer_enrollment' => ['group' => 'promotions', 'title' => translate('BOGO offer enrollments'), 'hint' => translate('When a store is invited to a BOGO offer, or its enrollment is approved or rejected.')],
    'store_happy_hour_enrollment' => ['group' => 'promotions', 'title' => translate('Happy hour enrollments'), 'hint' => translate('When a store is invited to a happy hour, or its enrollment is approved or rejected.')],
    'store_advertisement_create_by_admin' => ['group' => 'advertisements', 'title' => translate('Advertisement created by admin'), 'hint' => translate('When the admin creates an advertisement for a store.')],
    'store_advertisement_approval' => ['group' => 'advertisements', 'title' => translate('Advertisement request approved'), 'hint' => translate('When the admin approves a store\'s advertisement request.')],
    'store_advertisement_deny' => ['group' => 'advertisements', 'title' => translate('Advertisement request denied'), 'hint' => translate('When the admin denies a store\'s advertisement request.')],
    'store_advertisement_resume' => ['group' => 'advertisements', 'title' => translate('Advertisement running again'), 'hint' => translate('When a paused advertisement is resumed.')],
    'store_advertisement_pause' => ['group' => 'advertisements', 'title' => translate('Advertisement on hold'), 'hint' => translate('When a running advertisement is paused.')],
    'store_subscription_success' => ['group' => 'subscription', 'title' => translate('Subscription started'), 'hint' => translate('When a store\'s subscription payment succeeds and its plan starts.')],
    'store_subscription_renew' => ['group' => 'subscription', 'title' => translate('Subscription renewed'), 'hint' => translate('When a store\'s plan is renewed for another billing period.')],
    'store_subscription_shift' => ['group' => 'subscription', 'title' => translate('Subscription plan switched'), 'hint' => translate('When a store switches to a different subscription plan.')],
    'store_subscription_cancel' => ['group' => 'subscription', 'title' => translate('Subscription canceled'), 'hint' => translate('When a store\'s subscription is canceled.')],
    'store_subscription_plan_update' => ['group' => 'subscription', 'title' => translate('Subscription plan updated'), 'hint' => translate('When the admin changes the plan a store is subscribed to.')],

    'customer_registration' => ['group' => 'registration', 'title' => translate('Account created'), 'hint' => translate('When a customer signs up.')],
    'customer_pos_registration' => ['group' => 'registration', 'title' => translate('Account created at POS'), 'hint' => translate('When staff create a customer account from the POS.')],
    'customer_order_notification' => ['group' => 'orders', 'title' => translate('Order updates'), 'hint' => translate('New orders and every change to their status.')],
    'customer_delivery_verification' => ['group' => 'orders', 'title' => translate('Delivery verification'), 'hint' => translate('The code a customer gives the deliveryman to confirm delivery.')],
    'customer_delivery_verification_otp' => ['group' => 'orders', 'title' => translate('Delivery verification code'), 'hint' => translate('Sends the one-time code a customer shares at delivery.')],
    'customer_refund_request_approval' => ['group' => 'orders', 'title' => translate('Refund approved'), 'hint' => translate('When the admin approves a customer\'s refund request.')],
    'customer_refund_request_rejaction' => ['group' => 'orders', 'title' => translate('Refund rejected'), 'hint' => translate('When the admin rejects a customer\'s refund request.')],
    'customer_account_block' => ['group' => 'account', 'title' => translate('Account blocked'), 'hint' => translate('When the admin blocks a customer\'s account.')],
    'customer_account_unblock' => ['group' => 'account', 'title' => translate('Account unblocked'), 'hint' => translate('When the admin restores a customer\'s access.')],
    'customer_add_fund_to_wallet' => ['group' => 'wallet', 'title' => translate('Wallet top-up'), 'hint' => translate('When funds are added to a customer\'s wallet.')],
    'customer_pos_order_wallet_notification' => ['group' => 'wallet', 'title' => translate('POS wallet payment'), 'hint' => translate('When a customer pays with their wallet at the POS.')],
    'customer_offline_payment_approve' => ['group' => 'wallet', 'title' => translate('Offline payment approved'), 'hint' => translate('When the admin verifies a customer\'s offline payment.')],
    'customer_offline_payment_deny' => ['group' => 'wallet', 'title' => translate('Offline payment rejected'), 'hint' => translate('When the admin rejects a customer\'s offline payment.')],
    'customer_cashback' => ['group' => 'rewards', 'title' => translate('Cashback earned'), 'hint' => translate('When a customer receives cashback on an order.')],
    'customer_loyalty_point_earning' => ['group' => 'rewards', 'title' => translate('Loyalty points earned'), 'hint' => translate('When a customer earns loyalty points.')],
    'customer_referral_bonus_earning' => ['group' => 'rewards', 'title' => translate('Referral bonus earned'), 'hint' => translate('When a customer earns a bonus from a referral.')],
    'customer_new_referral_join' => ['group' => 'rewards', 'title' => translate('New referral joined'), 'hint' => translate('When someone signs up with a customer\'s referral code.')],
    'customer_bogo_offer' => ['group' => 'promotions', 'title' => translate('BOGO offer live'), 'hint' => translate('When a BOGO offer goes live at a store in the customer\'s zone.')],
    'customer_happy_hour_offer' => ['group' => 'promotions', 'title' => translate('Happy hour live'), 'hint' => translate('When a happy hour goes live at a store in the customer\'s zone.')],

    'deliveryman_registration' => ['group' => 'registration', 'title' => translate('Registration received'), 'hint' => translate('When a deliveryman finishes signing up.')],
    'deliveryman_registration_approval' => ['group' => 'registration', 'title' => translate('Registration approved'), 'hint' => translate('When the admin approves a deliveryman\'s registration.')],
    'deliveryman_registration_deny' => ['group' => 'registration', 'title' => translate('Registration rejected'), 'hint' => translate('When the admin rejects a deliveryman\'s registration.')],
    'deliveryman_order_notification' => ['group' => 'orders', 'title' => translate('Order updates'), 'hint' => translate('New orders and every change to their status.')],
    'deliveryman_order_assign_unassign' => ['group' => 'orders', 'title' => translate('Order assigned or unassigned'), 'hint' => translate('When an order is assigned to or taken from a deliveryman.')],
    'deliveryman_account_block' => ['group' => 'account', 'title' => translate('Account blocked'), 'hint' => translate('When the admin blocks a deliveryman\'s account.')],
    'deliveryman_account_unblock' => ['group' => 'account', 'title' => translate('Account unblocked'), 'hint' => translate('When the admin restores a deliveryman\'s access.')],
    'deliveryman_forget_password' => ['group' => 'account', 'title' => translate('Password reset'), 'hint' => translate('When a deliveryman asks to reset their password.')],
    'deliveryman_collect_cash' => ['group' => 'wallet', 'title' => translate('Cash collected'), 'hint' => translate('When the admin collects cash a deliveryman is holding.')],
    'deliveryman_withdraw_approve' => ['group' => 'wallet', 'title' => translate('Withdrawal approved'), 'hint' => translate('When the admin approves a deliveryman\'s withdrawal request.')],
    'deliveryman_withdraw_rejaction' => ['group' => 'wallet', 'title' => translate('Withdrawal rejected'), 'hint' => translate('When the admin rejects a deliveryman\'s withdrawal request.')],
    'deliveryman_loyalty_point_transaction' => ['group' => 'rewards', 'title' => translate('Loyalty points'), 'hint' => translate('When a deliveryman earns or spends loyalty points.')],
    'deliveryman_referral_bonus' => ['group' => 'rewards', 'title' => translate('Referral bonus earned'), 'hint' => translate('When a deliveryman earns a bonus from a referral.')],
    'deliveryman_referral_notification' => ['group' => 'rewards', 'title' => translate('New referral joined'), 'hint' => translate('When someone signs up with a deliveryman\'s referral code.')],
])
@php($topic_order = array_flip(array_keys($topics)))
@php($data = $data->sortBy(fn ($item) => $topic_order[$item->key] ?? PHP_INT_MAX))
@php($channels = array_map(fn ($channel) => $channel + [
    'available' => $data->filter(fn ($item) => $item->{$channel['column']} !== 'disable')->count(),
    'on' => $data->filter(fn ($item) => $item->{$channel['column']} === 'active')->count(),
], [
    ['column' => 'push_notification_status', 'type' => 'push_notification', 'label' => translate('Push notification'), 'icon' => 'tio-notifications-on-outlined'],
    ['column' => 'mail_status', 'type' => 'Mail', 'label' => translate('Mail'), 'icon' => 'tio-email-outlined'],
    ['column' => 'sms_status', 'type' => 'SMS', 'label' => translate('SMS'), 'icon' => 'tio-sms'],
]))
@php($columns = array_filter($channels, fn ($channel) => $channel['available'] > 0))
@php($has_unused = collect($columns)->contains(fn ($channel) => $channel['available'] < $data->count()))
@php($active_type = request()?->type ?? 'admin')
@php($tabs = [
    'admin' => translate('admin'),
    'store' => translate('Store'),
    'customers' => translate('customers'),
    'deliveryman' => translate('Deliveryman'),
])

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <i class="tio-notifications-on-outlined"></i>
                    <span>{{ translate('messages.Notification Channels Setup') }}</span>
                </h1>
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" data-toggle="modal" data-target="#notification-how-it-works">
                <i class="tio-info-outined"></i>{{ translate('How it works') }}
            </button>
        </div>

        <ul class="nav nav-tabs border-0 nav--tabs nav--pills mb-3">
            @foreach ($tabs as $type => $label)
                <li class="nav-item">
                    <a class="nav-link {{ $active_type === $type ? 'active' : '' }}" href="{{ route('admin.business-settings.notification_setup', ['type' => $type]) }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <div class="tps nts">
            <div class="nts-summary" id="notificationSummary">
                @foreach ($channels as $channel)
                    <div class="nts-channel {{ $channel['available'] ? '' : 'is-unavailable' }}">
                        <span class="nts-channel__icon"><i class="{{ $channel['icon'] }}" aria-hidden="true"></i></span>
                        <div class="nts-channel__body">
                            <span class="nts-channel__name">{{ $channel['label'] }}</span>
                            @if ($channel['available'])
                                <span class="nts-channel__value">{{ translate('on') }}: {{ $channel['on'] }}/{{ $channel['available'] }}</span>
                                <span class="nts-channel__bar" role="presentation"><span style="inline-size: {{ round($channel['on'] / $channel['available'] * 100) }}%"></span></span>
                            @else
                                <span class="nts-channel__value">{{ translate('Not offered') }}</span>
                                <p class="nts-channel__note">{{ translate('No topic on this tab uses this channel.') }}</p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="tps-card">
                @if ($data->isEmpty() || empty($columns))
                    <div class="empty--data">
                        <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                        <h5>{{ translate('No data found') }}</h5>
                    </div>
                @else
                    <div class="table-responsive datatable-custom">
                        <table class="table table-borderless table-thead-bordered table-align-middle card-table nts-table">
                            <thead class="thead-light">
                                <tr>
                                    <th scope="col">{{ translate('Topics') }}</th>
                                    @foreach ($columns as $channel)
                                        <th scope="col" class="nts-col-channel"><i class="{{ $channel['icon'] }}" aria-hidden="true"></i>{{ $channel['label'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            @foreach ($groups as $group => $group_label)
                                @php($group_items = $data->filter(fn ($item) => ($topics[$item->key]['group'] ?? 'other') === $group))
                                @continue($group_items->isEmpty())
                                <tbody>
                                    <tr class="nts-group">
                                        <th scope="colgroup" colspan="{{ count($columns) + 1 }}">{{ $group_label }}</th>
                                    </tr>
                                    @foreach ($group_items as $item)
                                        @php($topic_title = $topics[$item->key]['title'] ?? $item->title)
                                        <tr>
                                            <td class="nts-topic">
                                                <span class="nts-topic__title">{{ $topic_title }}</span>
                                                <span class="nts-topic__hint">{{ $topics[$item->key]['hint'] ?? $item->sub_title }}</span>
                                            </td>
                                            @foreach ($columns as $channel)
                                                <td class="nts-col-channel">
                                                    @if ($item->{$channel['column']} === 'disable')
                                                        <span class="nts-state nts-state--na" title="{{ translate('This channel is not used for this topic.') }}">
                                                            <span aria-hidden="true">&mdash;</span>
                                                            <span class="sr-only">{{ translate('Not available') }}</span>
                                                        </span>
                                                    @else
                                                        @php($is_on = $item->{$channel['column']} === 'active')
                                                        <div class="status-toggle" data-status="{{ $is_on ? 1 : 0 }}">
                                                            <label class="toggle-switch toggle-switch-sm" for="notification-{{ $channel['type'] }}-{{ $item->key }}">
                                                                <input type="checkbox" id="notification-{{ $channel['type'] }}-{{ $item->key }}"
                                                                       class="toggle-switch-input" data-status-toggle data-url-fixed
                                                                       data-url="{{ route('admin.business-settings.notification_status_change', ['key' => $item->key, 'user_type' => $item->type, 'type' => $channel['type']]) }}"
                                                                       data-label-on="{{ translate('on') }}" data-label-off="{{ translate('off') }}"
                                                                       data-ajax-refresh="#notificationSummary"
                                                                       aria-label="{{ $topic_title }}: {{ $channel['label'] }}"
                                                                       @checked($is_on)>
                                                                <span class="toggle-switch-label">
                                                                    <span class="toggle-switch-indicator"></span>
                                                                </span>
                                                            </label>
                                                            <span class="status-toggle__text" aria-live="polite">{{ $is_on ? translate('on') : translate('off') }}</span>
                                                        </div>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                    <div class="tps-card__foot nts-legend">
                        @if ($has_unused)
                            <span class="nts-legend__item">
                                <span class="nts-state nts-state--na" aria-hidden="true">&mdash;</span>
                                {{ translate('This channel is not used for this topic.') }}
                            </span>
                        @endif
                        <span class="nts-legend__item nts-legend__item--save">
                            <i class="tio-checkmark-circle-outlined" aria-hidden="true"></i>{{ translate('Changes save as soon as you flip a switch.') }}
                        </span>
                    </div>
                @endif
            </div>
        </div>

        <div class="modal fade" id="notification-how-it-works" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered status-warning-modal">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                            <span aria-hidden="true" class="tio-clear"></span>
                        </button>
                    </div>
                    <div class="modal-body pb-5 pt-0">
                        <div class="max-349 mx-auto mb-20 text-center">
                            <img width="80" src="{{ asset('public/assets/admin/img/modal/bell.png') }}" class="mb-20" alt="">
                            <h3>{{ translate('Notification setup') }}</h3>
                            <p>{{ translate('Enable or disable the notification channel to control notifications for a specific feature or topic.') }}</p>
                            <p><strong>{{ translate('For example,') }}</strong> {{ translate('If the \'Order Placed\' notification is off, the customer gets no push notification when an order is placed.') }}</p>
                        </div>
                        <div class="btn--container justify-content-center">
                            <button data-dismiss="modal" type="button" class="btn btn--primary min-w-120"><i class="tio-checkmark-circle-outlined"></i> {{ translate('Okay, Got it') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
