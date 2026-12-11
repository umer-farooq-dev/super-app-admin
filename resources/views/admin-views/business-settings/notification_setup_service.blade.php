@extends('layouts.admin.app')

@section('title', translate('messages.Notification Channels'))
@section('notification_setup_type')
active
@endsection
@section('notification_setup_service')
active
@endsection

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/notification-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/notification-setup.css')) }}">
@endpush

@php($groups = [
    'registration' => translate('registration'),
    'bookings' => translate('Bookings'),
    'requests' => translate('Requests'),
    'account' => translate('Account'),
    'wallet' => translate('Wallet'),
    'subscription' => translate('Subscription'),
    'other' => translate('Other'),
])
@php($topics = [
    'service_provider_self_registration' => ['group' => 'registration', 'title' => translate('Provider sign-up'), 'hint' => translate('When a provider registers through the website or app.')],
    'service_provider_withdraw_request' => ['group' => 'requests', 'title' => translate('Provider withdrawal request'), 'hint' => translate('When a provider asks to withdraw its earnings.')],

    'service_provider_registration' => ['group' => 'registration', 'title' => translate('Registration received'), 'hint' => translate('When a provider finishes signing up.')],
    'service_provider_registration_approval' => ['group' => 'registration', 'title' => translate('Registration approved'), 'hint' => translate('When the admin approves a provider\'s registration.')],
    'service_provider_registration_deny' => ['group' => 'registration', 'title' => translate('Registration rejected'), 'hint' => translate('When the admin rejects a provider\'s registration.')],
    'service_provider_booking_notification' => ['group' => 'bookings', 'title' => translate('Booking updates'), 'hint' => translate('New bookings and every change to their status.')],
    'service_provider_account_block' => ['group' => 'account', 'title' => translate('Account blocked'), 'hint' => translate('When the admin blocks a provider\'s account.')],
    'service_provider_account_unblock' => ['group' => 'account', 'title' => translate('Account unblocked'), 'hint' => translate('When the admin restores a provider\'s access.')],
    'service_provider_withdraw_approve' => ['group' => 'wallet', 'title' => translate('Withdrawal approved'), 'hint' => translate('When the admin approves a provider\'s withdrawal request.')],
    'service_provider_withdraw_rejaction' => ['group' => 'wallet', 'title' => translate('Withdrawal rejected'), 'hint' => translate('When the admin rejects a provider\'s withdrawal request.')],
    'service_provider_subscription_success' => ['group' => 'subscription', 'title' => translate('Subscription started'), 'hint' => translate('When a provider\'s subscription payment succeeds and its plan starts.')],
    'service_provider_subscription_renew' => ['group' => 'subscription', 'title' => translate('Subscription renewed'), 'hint' => translate('When a provider\'s plan is renewed for another billing period.')],
    'service_provider_subscription_shift' => ['group' => 'subscription', 'title' => translate('Subscription plan switched'), 'hint' => translate('When a provider switches to a different subscription plan.')],
    'service_provider_subscription_cancel' => ['group' => 'subscription', 'title' => translate('Subscription canceled'), 'hint' => translate('When a provider\'s subscription is canceled.')],
    'service_provider_subscription_plan_update' => ['group' => 'subscription', 'title' => translate('Subscription plan updated'), 'hint' => translate('When the admin changes the plan a provider is subscribed to.')],

    'service_customer_booking_notification' => ['group' => 'bookings', 'title' => translate('Booking updates'), 'hint' => translate('New bookings and every change to their status.')],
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
    'provider' => translate('Provider'),
    'customers' => translate('customers'),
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
                    <a class="nav-link {{ $active_type === $type ? 'active' : '' }}" href="{{ route('admin.business-settings.notification_setup', ['module' => 'service', 'type' => $type]) }}">{{ $label }}</a>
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
