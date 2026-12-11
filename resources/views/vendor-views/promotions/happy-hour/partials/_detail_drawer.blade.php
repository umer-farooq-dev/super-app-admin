@php($state = ! $enrollment
    ? 'not_joined'
    : ($enrollment->status === 'pending'
        ? ($enrollment->requested_by === 'admin' ? 'admin_requested' : 'pending')
        : $enrollment->status))

@php($statusBadge = [
    'pending' => ['badge-soft-info', translate('messages.Pending')],
    'admin_requested' => ['badge-soft-secondary', translate('Admin requested')],
    'approved' => ['badge-soft-success', translate('messages.Approved')],
    'rejected' => ['badge-soft-danger', translate('messages.Rejected')],
][$state] ?? null)

<?php
    $facts = [
        translate('messages.Discount') => $happyHour->discount.'%',
        translate('Min order amount') => $happyHour->min_order_amount
            ? \App\CentralLogics\Helpers::format_currency($happyHour->min_order_amount)
            : translate('N/A'),
    ];

    if ($happyHour->start_time && $happyHour->end_time) {
        $facts[translate('Offer active')] =
            \App\CentralLogics\Helpers::time_format($happyHour->start_time)
            .' - '.\App\CentralLogics\Helpers::time_format($happyHour->end_time)
            .' ('.\App\Models\HappyHour::DURATION_MINUTES.' '.translate('messages.Minutes').')';
    }

    if ($happyHour->duration_type === \App\Models\HappyHour::DURATION_WEEKLY && $happyHour->weekly_days) {
        $facts[translate('messages.Weekly')] = implode(', ', $happyHour->weekly_days);
    }

    if ($happyHour->duration_type === \App\Models\HappyHour::DURATION_CUSTOM) {
        $facts[translate('messages.days_selected')] = count($happyHour->custom_days ?? []);
    } else {
        $facts[translate('Schedule date')] = $happyHour->is_permanent
            ? translate('messages.Permanent')
            : ($happyHour->start_date ? $happyHour->start_date->format('d M Y') : translate('N/A'))
                .' - '.($happyHour->end_date ? $happyHour->end_date->format('d M Y') : translate('N/A'));
    }

    $description = $happyHour->short_description ?? '';
    $has_leave = $happyHour->actions['can_leave'] || $happyHour->actions['can_cancel'];
?>

<div class="tps tps-drawer vpr-drawer">
    <div class="custom-offcanvas-header tps-drawer__head">
        <span class="tps-card__brand"><i class="tio-time"></i></span>
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ translate('Happy hour') }} #{{ $happyHour->id }}</h3>
            <div class="vpr-drawer__badges">
                @if($happyHour->has_ended)
                    <span class="badge badge-soft-secondary">{{ translate('messages.Expired') }}</span>
                @elseif($statusBadge)
                    <span class="badge {{ $statusBadge[0] }}">{{ $statusBadge[1] }}</span>
                @endif
                @include('vendor-views.promotions.partials._live_state', [
                    'visibility' => $happyHour->visibility,
                    'inline' => true,
                ])
            </div>
        </div>
        <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('Close') }}"><i class="tio-clear"></i></button>
    </div>

    <div class="tps-drawer__body">
        <div class="tps-drawer__section">
            <img class="vpr-drawer__cover onerror-image"
                 data-onerror-image="{{ asset('public/assets/admin/img/900x400/img1.jpg') }}"
                 src="{{ $happyHour->cover_image_full_url }}" alt="">

            <h4 class="vpr-drawer__title">{{ $happyHour->title }}</h4>

            @if($description !== '')
                <p class="vpr-drawer__desc">
                    @if(Str::length($description) > 140)
                        <span class="description-short">{{ Str::limit($description, 140, '...') }}</span>
                        <span class="description-full d-none">{{ $description }}</span>
                        <a href="javascript:" class="toggle-description">{{ translate('See more') }}</a>
                    @else
                        {{ $description }}
                    @endif
                </p>
            @endif
        </div>

        <div class="tps-drawer__section">
            <div class="tps-drawer__panel">
                <dl class="vpr-facts">
                    @foreach($facts as $label => $value)
                        <dt>{{ $label }}</dt>
                        <dd>{{ $value }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>

        @if(! empty($hiddenReasons))
            <div class="tps-drawer__section">
                <div class="tps-note tps-note--warn">
                    <i class="tio-warning-outlined"></i>
                    <div>
                        <strong>{{ translate('messages.Why customers can not see this happy hour right now') }}</strong>
                        <ul>
                            @foreach($hiddenReasons as $reason)
                                <li>{{ $reason }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        @if($state === 'rejected' && $enrollment->rejection_reason)
            <div class="tps-drawer__section">
                <div class="tps-note tps-note--danger">
                    <i class="tio-clear-circle-outlined"></i>
                    <div class="flex-grow-1">
                        <strong>
                            {{ $enrollment->rejected_by === 'store'
                                ? translate('messages.You declined this happy hour')
                                : translate('messages.The admin denied this request') }}
                        </strong>
                        <div class="vpr-reason">
                            <span class="d-block opacity-75">{{ translate('Rejection reason') }}</span>
                            {{ $enrollment->rejection_reason }}
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <div class="tps-drawer__foot">
        @if($happyHour->actions['can_respond'])
            <button type="button" class="btn btn-soft-danger reject-enrollment"
                    data-url="{{ route('vendor.happy-hour.respond', [$happyHour->id, 'rejected']) }}">
                {{ translate('messages.Deny') }}
            </button>
            <button type="button" class="btn btn--primary happy-hour-join"
                    data-url="{{ route('vendor.happy-hour.respond', [$happyHour->id, 'approved']) }}">
                {{ translate('messages.Approval') }}
            </button>
        @elseif($has_leave)
            <button type="button" class="btn btn--reset offcanvas-close">
                {{ translate('messages.Cancel') }}
            </button>
            <button type="button" class="btn btn--danger form-alert"
                    data-id="drawer-leave-hh-{{ $happyHour->id }}"
                    data-message="{{ $happyHour->actions['can_leave']
                        ? translate('Want to leave this happy hour?')
                        : translate('Want to cancel this request?') }}">
                {{ $happyHour->actions['can_leave'] ? translate('messages.Leave') : translate('Cancel request') }}
            </button>
        @elseif($happyHour->actions['can_join'])
            <button type="button" class="btn btn--reset offcanvas-close">
                {{ translate('messages.Cancel') }}
            </button>
            <button type="button" class="btn btn--primary happy-hour-join"
                    data-form="drawer-join-hh-{{ $happyHour->id }}">
                {{ translate('messages.Join') }}
            </button>
        @elseif($state === 'admin_requested')
            @php($lockedReason = translate('This happy hour has already ended'))
            <span data-toggle="tooltip" title="{{ $lockedReason }}">
                <button type="button" class="btn btn-soft-danger" disabled>
                    {{ translate('messages.Deny') }}
                </button>
            </span>
            <span data-toggle="tooltip" title="{{ $lockedReason }}">
                <button type="button" class="btn btn--primary" disabled>
                    {{ translate('messages.Approval') }}
                </button>
            </span>
        @else
            <button type="button" class="btn btn--reset offcanvas-close">
                {{ translate('Close') }}
            </button>
        @endif
    </div>

    @if(! $happyHour->actions['can_respond'] && $has_leave)
        <form action="{{ route('vendor.happy-hour.leave', $happyHour->id) }}" method="post"
              id="drawer-leave-hh-{{ $happyHour->id }}" class="d-none">
            @csrf @method('delete')
        </form>
    @elseif(! $happyHour->actions['can_respond'] && $happyHour->actions['can_join'])
        <form action="{{ route('vendor.happy-hour.join', $happyHour->id) }}" method="post"
              id="drawer-join-hh-{{ $happyHour->id }}" class="d-none">
            @csrf
        </form>
    @endif
</div>
