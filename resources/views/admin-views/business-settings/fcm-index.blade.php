@extends('layouts.admin.app')

@section('title',translate('FCM Settings'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/fcm-index.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/fcm-index.css')) }}">
@endpush

@section('content')
    @php($mod_type = request('module_type') ?: 'grocery')
    @php($language = \App\CentralLogics\Helpers::get_business_settings('language', false) ?? null)
    @php($languages = $language ? json_decode($language) : [])
    @php($defaultLang = $languages[0] ?? 'en')
    @php($pro_member_enabled = \App\CentralLogics\Helpers::get_business_settings('pro_member_status') == 1)
    @php($order_messages = \App\Models\NotificationMessage::with('translations')->where('module_type', $mod_type)->get()->unique('key')->keyBy('key'))
    @php($shared_messages = \App\Models\NotificationMessage::with('translations')->whereIn('key', ['monthly_order_reminder', 'subscription_expire_reminder', 'subscription_activated', 'subscription_expired', 'subscription_canceled'])->get()->unique('key')->keyBy('key'))
    @php($monthly_order_reminder_days_before = \App\CentralLogics\Helpers::get_business_settings('monthly_order_reminder_days_before') ?? 3)
    @php($monthly_order_reminder_before_unit = \App\CentralLogics\Helpers::get_business_settings('monthly_order_reminder_before_unit') ?? 'day')
    @php($message_text = fn ($message, $lang) => $message?->translations->first(fn ($t) => $t->locale == $lang && $t->key == $message->key)?->value)
    @php($is_parcel = $mod_type == 'parcel')
    @php($order_tokens = ['{userName}' => translate('Customer name'), '{storeName}' => translate('Store name'), '{orderId}' => translate('Order ID'), '{deliveryManName}' => translate('Deliveryman name')])
    @php($customer_tokens = ['{userName}' => translate('Customer name')])
    @php($order_groups = [
        [
            'icon' => 'tio-shopping-cart-outlined',
            'title' => translate('Order progress'),
            'subtitle' => translate('Sent to the customer as their order moves through each status.'),
            'rows' => array_filter([
                ['key' => 'order_pending_message', 'field' => 'pending_message', 'status' => 'pending_status', 'label' => translate('Order pending'), 'hint' => translate('When the customer places an order.')],
                ['key' => 'order_confirmation_msg', 'field' => 'confirm_message', 'status' => 'confirm_status', 'label' => translate('Order confirmed'), 'hint' => translate('When the store confirms the order.')],
                $is_parcel ? null : ['key' => 'order_processing_message', 'field' => 'processing_message', 'status' => 'processing_status', 'label' => translate('Order processing'), 'hint' => translate('When the store starts preparing the order.')],
                $is_parcel ? null : ['key' => 'order_handover_message', 'field' => 'order_handover_message', 'status' => 'order_handover_message_status', 'label' => translate('Order handed over'), 'hint' => translate('When the store hands the order to the deliveryman.')],
                ['key' => 'out_for_delivery_message', 'field' => 'out_for_delivery_message', 'status' => 'out_for_delivery_status', 'label' => translate('Out for delivery'), 'hint' => translate('When the deliveryman picks up the order.')],
                ['key' => 'order_delivered_message', 'field' => 'delivered_message', 'status' => 'delivered_status', 'label' => translate('Order delivered'), 'hint' => translate('When an order without a deliveryman is marked delivered.')],
            ]),
        ],
        [
            'icon' => 'tio-bike',
            'title' => translate('Deliveryman updates'),
            'subtitle' => translate('Sent to the customer when a deliveryman takes on or completes their order.'),
            'rows' => [
                ['key' => 'delivery_boy_assign_message', 'field' => 'delivery_boy_assign_message', 'status' => 'delivery_boy_assign_status', 'label' => translate('Deliveryman assigned'), 'hint' => translate('When a deliveryman accepts the order.')],
                ['key' => 'delivery_boy_delivered_message', 'field' => 'delivery_boy_delivered_message', 'status' => 'delivery_boy_delivered_status', 'label' => translate('Delivered by deliveryman'), 'hint' => translate('When the deliveryman marks the order delivered.')],
            ],
        ],
        [
            'icon' => 'tio-replay',
            'title' => translate('Cancellations and refunds'),
            'subtitle' => translate('Sent to the customer when an order is canceled or a refund is settled.'),
            'rows' => array_filter([
                ['key' => 'order_cancled_message', 'field' => 'order_cancled_message', 'status' => 'order_cancled_message_status', 'label' => translate('Order canceled'), 'hint' => translate('When the order is canceled.')],
                $is_parcel ? null : ['key' => 'order_refunded_message', 'field' => 'order_refunded_message', 'status' => 'order_refunded_message_status', 'label' => translate('Order refunded'), 'hint' => translate('When the refund request is approved.')],
                $is_parcel ? null : ['key' => 'refund_request_canceled', 'field' => 'refund_request_canceled', 'status' => 'refund_request_canceled_status', 'label' => translate('Refund request canceled'), 'hint' => translate('When the refund request is rejected.')],
            ]),
        ],
        [
            'icon' => 'tio-money-vs',
            'title' => translate('Offline payment'),
            'subtitle' => translate('Sent to the customer after an offline payment is reviewed.'),
            'rows' => [
                ['key' => 'offline_order_accept_message', 'field' => 'offline_order_accept_message', 'status' => 'offline_order_accept_message_status', 'label' => translate('Payment verified'), 'hint' => translate('When the offline payment is verified.')],
                ['key' => 'offline_order_deny_message', 'field' => 'offline_order_deny_message', 'status' => 'offline_order_deny_message_status', 'label' => translate('Payment denied'), 'hint' => translate('When the offline payment is denied.')],
            ],
        ],
    ])
    @php($duration_units = ['day' => translate('messages.Day'), 'week' => translate('messages.week'), 'month' => translate('messages.month')])
    @php($expire_units = ['hour' => translate('messages.Hour'), 'days' => translate('messages.days')])

    <div class="content container-fluid tps fcm">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{asset('public/assets/admin/img/outline/firebase.svg')}}" alt="">
                    </span>
                    <span>{{translate('messages.Firebase push notification setup')}}</span>
                </h1>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="#push-notify-modal">
                    <i class="tio-info-outined"></i> {{ translate('Read Documentation') }}
                </button>
            </div>
        </div>

        <nav class="tps-nav" aria-label="{{ translate('Push notification') }}">
            <div class="tps-nav__scroll">
                <a href="{{ route('admin.business-settings.fcm-index') }}" class="tps-nav__item is-active" aria-current="page">
                    <i class="tio-notifications-on-outlined"></i>
                    <span>{{ translate('Push notification') }}</span>
                </a>
                <a href="{{ route('admin.business-settings.fcm-config') }}" class="tps-nav__item">
                    <i class="tio-settings-outlined"></i>
                    <span>{{ translate('Firebase Configuration') }}</span>
                </a>
            </div>
        </nav>

        <div class="tps-card mb-3">
            <div class="fcm-toolbar">
                <div class="fcm-toolbar__langs">
                    @if($languages)
                        <span class="fcm-toolbar__label">{{ translate('Language') }}</span>
                        <div class="js-nav-scroller hs-nav-scroller-horizontal">
                            <ul class="nav nav-tabs border-0">
                                @foreach($languages as $lang)
                                    <li class="nav-item">
                                        <a class="nav-link lang_link {{$lang == $defaultLang ? 'active' : ''}}" href="#" id="{{$lang}}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . ' (' . strtoupper($lang) . ')' }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
                <div class="fcm-toolbar__module">
                    <label class="fcm-toolbar__label" for="fcm-module-type">{{ translate('Module') }}</label>
                    <select name="module_type" id="fcm-module-type" class="form-control js-select2-custom set-filter"
                        data-url="{{url()->full()}}"
                        data-filter="module_type"
                        title="{{translate('messages.Select modules')}}">
                        @foreach (config('module.module_type') as $module)
                            @continue($module === 'rental' && !addon_published_status('Rental'))
                            @continue($module === 'ride-share' && !addon_published_status('RideShare'))
                            <option value="{{$module}}" {{$mod_type == $module ? 'selected' : ''}}>
                                {{ucfirst(translate($module))}}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            @if (count($languages) > 1 && in_array('en', $languages))
                <p class="fcm-toolbar__note">
                    <i class="tio-info-outined" aria-hidden="true"></i>
                    {{ translate('Turn messages on or off on the English tab. Other languages only hold translations of the text.') }}
                </p>
            @endif
        </div>

        <form action="{{route('admin.business-settings.update-fcm-messages')}}" method="post"
            enctype="multipart/form-data" class="row g-3" id="push-notify">
            @csrf

            @foreach($languages as $lang)
                <div class="col-12 {{$lang != $defaultLang ? 'd-none' : ''}} lang_form" id="{{$lang}}-form">
                    <div class="row g-3">
                        @foreach ($order_groups as $group)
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
                                        @include('admin-views.business-settings.partials._fcm-tokens', ['tokens' => $order_tokens])
                                        <div class="fcm-list">
                                            @foreach ($group['rows'] as $row)
                                                @include('admin-views.business-settings.partials._fcm-message-row', [
                                                    'row' => $row + ['required' => true],
                                                    'message' => $order_messages->get($row['key']),
                                                ])
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach

                        <div class="col-12">
                            <div class="tps-card">
                                <div class="tps-card__head">
                                    <span class="tps-card__brand"><i class="tio-calendar-month"></i></span>
                                    <div class="tps-card__titles">
                                        <h2 class="tps-card__title">{{ translate('Monthly order reminder') }}</h2>
                                        <p class="tps-card__subtitle">{{ translate('Reminds customers who opted in at checkout to reorder before a month has passed.') }}</p>
                                    </div>
                                </div>
                                <div class="tps-card__body">
                                    @include('admin-views.business-settings.partials._fcm-tokens', ['tokens' => $customer_tokens])
                                    <div class="fcm-list">
                                        @include('admin-views.business-settings.partials._fcm-message-row', [
                                            'row' => ['field' => 'monthly_order_reminder', 'status' => 'monthly_order_reminder_status', 'label' => translate('Reorder reminder'), 'hint' => translate('Sent once to each customer who asked to be reminded.'), 'required' => true, 'images' => ['schedule-on', 'schedule-off']],
                                            'message' => $shared_messages->get('monthly_order_reminder'),
                                        ])
                                        @if ($lang == 'en')
                                            <div class="fcm-msg fcm-msg--setting">
                                                <div class="fcm-msg__meta">
                                                    <label class="fcm-msg__title" for="monthly_order_reminder_days_before">{{ translate('Send reminder before') }}</label>
                                                    <span class="fcm-msg__hint">{{ translate('How early to send it, counted back from one month after the order.') }}</span>
                                                </div>
                                                <div class="fcm-duration">
                                                    <input type="number" name="monthly_order_reminder_days_before" id="monthly_order_reminder_days_before" class="form-control"
                                                        value="{{ $monthly_order_reminder_days_before }}" min="1" placeholder="{{ translate('messages.Ex') }}: 3">
                                                    <select name="monthly_order_reminder_before_unit" class="custom-select form-control" aria-label="{{ translate('Send reminder before') }}">
                                                        @foreach ($duration_units as $unit => $unit_label)
                                                            <option value="{{ $unit }}" @selected($monthly_order_reminder_before_unit == $unit)>{{ $unit_label }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($pro_member_enabled)
                            <div class="col-12" id="subscription-notification-{{ $lang }}">
                                <div class="tps-card">
                                    <div class="tps-card__head">
                                        <span class="tps-card__brand"><i class="tio-crown-outlined"></i></span>
                                        <div class="tps-card__titles">
                                            <h2 class="tps-card__title">{{ translate('messages.Subscription notification') }}</h2>
                                            <p class="tps-card__subtitle">{{ translate('Messages Pro customers get about their subscription.') }}</p>
                                        </div>
                                        @if ($lang == 'en' && $subscription_reminder_enabled)
                                            <div class="tps-card__aside">
                                                <button type="button" class="btn btn--primary-light btn-sm" data-toggle="modal" data-target="#subscriptionSchedulerModal"><i class="tio-search"></i> {{ translate('Check dependencies') }}</button>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="tps-card__body">
                                        @include('admin-views.business-settings.partials._fcm-tokens', ['tokens' => $customer_tokens])
                                        <div class="fcm-list">
                                            @include('admin-views.business-settings.partials._fcm-message-row', [
                                                'row' => ['field' => 'subscription_expire_reminder', 'status' => 'subscription_expire_reminder_status', 'label' => translate('Subscription expire reminder'), 'hint' => translate('Before a Pro subscription runs out.'), 'fallback' => false, 'images' => ['schedule-on', 'schedule-off'], 'placeholder' => translate('messages.Your subscription expires soon. Please renew.')],
                                                'message' => $shared_messages->get('subscription_expire_reminder'),
                                            ])
                                            @if ($lang == 'en')
                                                <div class="fcm-msg fcm-msg--setting">
                                                    <div class="fcm-msg__meta">
                                                        <label class="fcm-msg__title" for="subscription_reminder_before_time">{{ translate('Send reminder before') }}</label>
                                                        <span class="fcm-msg__hint">{{ translate('How long before the subscription expires.') }}</span>
                                                    </div>
                                                    <div class="fcm-duration">
                                                        <input type="number" name="subscription_reminder_before_time" id="subscription_reminder_before_time" class="form-control"
                                                            value="{{ $subscription_reminder_before_time ?? 0 }}" min="0" placeholder="{{ translate('messages.Ex') }}: 3">
                                                        <select name="subscription_reminder_before" class="custom-select form-control" aria-label="{{ translate('Send reminder before') }}">
                                                            @foreach ($expire_units as $unit => $unit_label)
                                                                <option value="{{ $unit }}" @selected(($subscription_reminder_before ?? 'days') == $unit)>{{ $unit_label }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </div>
                                            @endif
                                            @include('admin-views.business-settings.partials._fcm-message-row', [
                                                'row' => ['field' => 'subscription_activated', 'status' => 'subscription_activated_status', 'label' => translate('Subscription activated'), 'hint' => translate('When a customer\'s Pro subscription starts.'), 'fallback' => false, 'images' => ['crown_on', 'crown_off'], 'placeholder' => translate('messages.Ex') . ': ' . translate('messages.Subscription activated successfully')],
                                                'message' => $shared_messages->get('subscription_activated'),
                                            ])
                                            @include('admin-views.business-settings.partials._fcm-message-row', [
                                                'row' => ['field' => 'subscription_expired', 'status' => 'subscription_expired_status', 'label' => translate('Subscription expired'), 'hint' => translate('When a Pro subscription runs out.'), 'fallback' => false, 'images' => ['status-on', 'status-off'], 'placeholder' => translate('messages.Ex') . ': ' . translate('messages.Your Subscription has been expired')],
                                                'message' => $shared_messages->get('subscription_expired'),
                                            ])
                                            @include('admin-views.business-settings.partials._fcm-message-row', [
                                                'row' => ['field' => 'subscription_canceled', 'status' => 'subscription_canceled_status', 'label' => translate('Subscription canceled'), 'hint' => translate('When a customer cancels their Pro subscription.'), 'fallback' => false, 'images' => ['status-on', 'status-off'], 'placeholder' => translate('messages.Ex') . ': ' . translate('messages.Your subscription has been canceled')],
                                                'message' => $shared_messages->get('subscription_canceled'),
                                            ])
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                    <input type="hidden" name="lang[]" value="{{$lang}}">
                    <input type="hidden" name="module_type" value="{{$mod_type}}">
                </div>
            @endforeach

            <div class="col-12 tps-actions--sticky">
                <div class="tps-card">
                    <div class="tps-card__foot">
                        <span class="tps-foot-note">{{ translate('Messages that are off keep their text but are not sent.') }}</span>
                        <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                        <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                    </div>
                </div>
            </div>
        </form>

        <div class="modal fade" id="push-notify-modal">
            <div class="modal-dialog status-warning-modal">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                            <span aria-hidden="true" class="tio-clear"></span>
                        </button>
                    </div>
                    <div class="modal-body pb-5 pt-0">
                        <div class="single-item-slider owl-carousel">
                            <div class="item">
                                <div class="mb-20">
                                    <div class="text-center">
                                        <img src="{{asset('/public/assets/admin/img/email-templates/3.png')}}" alt="" class="mb-20">
                                        <h5 class="modal-title">{{translate('Write a message in the notification body')}}</h5>
                                    </div>
                                    <p>
                                        {{ translate('You can add your message using placeholders to include dynamic content. Here are some examples of placeholders you can use') }}:
                                    </p>
                                    <ul>
                                        <li>{userName}: {{ translate('the name of the user.') }}</li>
                                        <li>{storeName}: {{ translate('the name of the store.') }}</li>
                                        <li>{orderId}: {{ translate('The order id.') }}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-center">
                            <div class="slide-counter"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if ($subscription_reminder_enabled)
        <?php
            $subscriptionCronLine = '* * * * * cd ' . base_path() . ' && php artisan schedule:run >> /dev/null 2>&1';
            $subscriptionSchedulerSupervisor = "[program:6ammart-scheduler]\n"
                . "process_name=%(program_name)s\n"
                . "command=php " . base_path('artisan') . " schedule:work\n"
                . "autostart=true\n"
                . "autorestart=true\n"
                . "user=www-data\n"
                . "numprocs=1\n"
                . "redirect_stderr=true\n"
                . "stdout_logfile=" . storage_path('logs/scheduler.log') . "\n"
                . "stopwaitsecs=60";
        ?>

        <div class="modal" id="subscriptionSchedulerModal" tabindex="-1" role="dialog" aria-labelledby="subscriptionSchedulerModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header modal-header--pro">
                        <span class="modal-header__icon" aria-hidden="true"><i class="tio-info-outined"></i></span>
                        <h5 class="modal-title" id="subscriptionSchedulerModalLabel">{{ translate('Subscription Reminder Scheduler Dependency') }}</h5>
                        <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="{{ translate('Close') }}"><span class="tio-clear" aria-hidden="true"></span></button>
                    </div>
                    <div class="modal-body">
                        <p class="fs-13 mb-3">
                            {{ translate('The scheduler runs customer-subscription:reminder on your chosen unit. It sends a push notification to Pro customers whose subscription expires within the window. Pick ONE launcher.') }}
                        </p>
                        <p class="fs-12 mb-3">
                            <span class="badge badge-soft-primary">
                                {{ translate('messages.Send reminder before Expire') }}: {{ $subscription_reminder_before_time }}
                                @switch($subscription_reminder_before)
                                    @case('hour') {{ translate('messages.Hour') }} @break
                                    @case('min')  {{ translate('messages.Minute') }} @break
                                    @default      {{ translate('messages.days') }}
                                @endswitch
                            </span>
                        </p>

                        <div class="bg-light rounded p-3 mb-3">
                            <h6 class="mb-2">{{ translate('Option') }} 1 — {{ translate('Cron drives the scheduler') }}</h6>
                            <p class="fs-12 mb-2">
                                {{ translate('Add this line to your crontab. Laravel decides when the subscription reminder fires.') }}
                            </p>
                            <div class="input--group input-group">
                                <input type="text" value="{{ $subscriptionCronLine }}" class="form-control" id="subscriptionCronCommand" readonly>
                                <button type="button" class="btn btn-primary subscriptionCronCopy"><i class="tio-copy"></i> {{ translate('Copy') }}</button>
                            </div>
                        </div>

                        <div class="bg-light rounded p-3 mb-0">
                            <h6 class="mb-2">{{ translate('Option') }} 2 — {{ translate('Supervisor drives the scheduler (no cron)') }}</h6>
                            <p class="fs-12 mb-2">
                                {{ translate('Use this if you can\'t install a cron entry. Supervisor keeps the scheduler worker running, and it runs your scheduled tasks every minute.') }}
                                {{ translate('Command') }}: <code>schedule:work</code>
                            </p>
                            <textarea class="form-control mb-2" id="subscriptionSchedulerSupervisorBlock" rows="10" readonly>{{ $subscriptionSchedulerSupervisor }}</textarea>
                            <button type="button" class="btn btn-primary subscriptionSchedulerSupervisorCopy"><i class="tio-copy"></i> {{ translate('Copy') }}</button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="tio-clear"></i> {{ translate('Close') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('script_2')
    <script>
        "use strict";
        $(function () {
            function copySubscriptionEl(id) {
                var el = document.getElementById(id);
                if (!el) return;
                el.select();
                el.setSelectionRange(0, 99999);
                try {
                    document.execCommand("copy");
                    toastr.success('{{ translate('Copied to clipboard') }}');
                } catch (err) {
                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(el.value).then(function () {
                            toastr.success('{{ translate('Copied to clipboard') }}');
                        });
                    }
                }
            }
            $(document).on('click', '.subscriptionCronCopy', function (e) {
                e.preventDefault();
                copySubscriptionEl('subscriptionCronCommand');
            });
            $(document).on('click', '.subscriptionSchedulerSupervisorCopy', function (e) {
                e.preventDefault();
                copySubscriptionEl('subscriptionSchedulerSupervisorBlock');
            });

            $(document).on('focusin', '.fcm-msg__input', function () {
                $(this).closest('.tps-card').data('fcmTarget', this);
            });

            $(document).on('click', '.fcm-token', function () {
                var card = $(this).closest('.tps-card');
                var target = card.data('fcmTarget') || card.find('.fcm-msg__input').get(0);
                if (!target) return;
                var token = $(this).data('token');
                var start = target.selectionStart ?? target.value.length;
                var end = target.selectionEnd ?? start;
                target.setRangeText(token, start, end, 'end');
                target.focus();
                target.dispatchEvent(new Event('input', {bubbles: true}));
            });

            function syncFcmRow(toggle) {
                var field = $(toggle).data('textarea-name');
                $('.fcm-msg[data-field="' + field + '"]').toggleClass('is-off', !toggle.checked);
                if ($(toggle).hasClass('add-required-attribute')) {
                    $('#en-form .' + field).prop('required', toggle.checked);
                }
            }

            $(document).on('change', '.fcm-msg__toggle', function () {
                syncFcmRow(this);
            });

            $('#toggle-modal').on('hidden.bs.modal', function () {
                $('.fcm-msg__toggle').each(function () {
                    syncFcmRow(this);
                });
            });

            $('#push-notify').on('reset', function () {
                var form = this;
                setTimeout(function () {
                    $(form).find('.fcm-msg__toggle').each(function () {
                        syncFcmRow(this);
                    });
                });
            });
        });
    </script>
@endpush
