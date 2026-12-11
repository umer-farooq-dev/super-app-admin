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

@php($facts = [
    translate('Offer created') => $offer->created_at->format('d M, Y h:i A'),
    translate('messages.Validity') => ($offer->start_date ? $offer->start_date->format('d M, Y h:i A') : translate('N/A'))
        .' - '.($offer->end_date ? $offer->end_date->format('d M, Y h:i A') : translate('N/A')),
    translate('Item quantity') => translate('Buy').': '.$offer->buy_qty.' · '.translate('Get').': '.$offer->get_qty,
    translate('Usage limit') => $offer->usage_limit_per_customer
        ? translate('messages.Per person').' '.$offer->usage_limit_per_customer.' '.translate('messages.Order')
        : translate('N/A'),
    translate('Usage limit total') => $offer->usage_limit_total
        ? $offer->usage_limit_total.' '.translate('messages.Order')
        : translate('N/A'),
])

@php($description = $offer->description ?? '')
@php($has_leave = $offer->actions['can_leave'] || $offer->actions['can_cancel'])

<div class="tps tps-drawer vpr-drawer">
    <div class="custom-offcanvas-header tps-drawer__head">
        <span class="tps-card__brand"><i class="tio-gift"></i></span>
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ translate('BOGO offer') }} #{{ $offer->id }}</h3>
            <div class="vpr-drawer__badges">
                @if($offer->has_ended)
                    <span class="badge badge-soft-secondary">{{ translate('messages.Expired') }}</span>
                @elseif($statusBadge)
                    <span class="badge {{ $statusBadge[0] }}">{{ $statusBadge[1] }}</span>
                @endif
                @include('vendor-views.promotions.partials._live_state', [
                    'visibility' => $offer->visibility,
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
                 src="{{ $offer->image_full_url }}" alt="">

            <h4 class="vpr-drawer__title">{{ $offer->title }}</h4>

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
                        <strong>{{ translate('messages.Why customers can not see this offer right now') }}</strong>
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
                                ? translate('messages.You declined this offer')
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

        @if($enrollment)
            <div class="tps-drawer__section">
                <div class="tps-drawer__panel">
                    @include('partials.bogo._enrollment_items', [
                        'enrollment' => $enrollment,
                        'addOnNames' => $addOnNames,
                        'addOnPrices' => $addOnPrices ?? collect(),
                        'surface' => 'bg-global-gray',
                    ])
                </div>
            </div>
        @endif
    </div>

    <div class="tps-drawer__foot">
        @if($offer->actions['can_respond'])
            <button type="button" class="btn btn-soft-danger reject-enrollment"
                    data-url="{{ route('vendor.bogo-offer.respond', [$offer->id, 'rejected']) }}">
                {{ translate('messages.Deny') }}
            </button>
            <button type="button" class="btn btn--primary respond-enrollment"
                    data-url="{{ route('vendor.bogo-offer.respond', [$offer->id, 'approved']) }}">
                {{ translate('messages.Approval') }}
            </button>
        @elseif($state === 'admin_requested')
            <span data-toggle="tooltip" title="{{ $offer->locked_reason }}">
                <button type="button" class="btn btn-soft-danger" disabled>
                    {{ translate('messages.Deny') }}
                </button>
            </span>
            <span data-toggle="tooltip" title="{{ $offer->locked_reason }}">
                <button type="button" class="btn btn--primary" disabled>
                    {{ translate('messages.Approval') }}
                </button>
            </span>
        @else
            <button type="button" class="btn btn--reset offcanvas-close">
                {{ translate('messages.Cancel') }}
            </button>

            @if($offer->actions['can_join'])
                <button type="button" class="btn btn--primary join-offer"
                        data-id="{{ $offer->id }}" data-buy="{{ $offer->buy_qty }}" data-get="{{ $offer->get_qty }}">
                    {{ translate('messages.Join') }}
                </button>
            @endif

            @if($offer->actions['can_resubmit'])
                <button type="button" class="btn btn-outline-primary edit-items"
                        data-id="{{ $offer->id }}" data-buy="{{ $offer->buy_qty }}" data-get="{{ $offer->get_qty }}"
                        data-payload="{{ json_encode($enrollment->pickerPayload()) }}">
                    {{ translate('Edit items') }}
                </button>
            @endif

            @if($has_leave)
                <button type="button" class="btn btn--danger form-alert"
                        data-id="drawer-leave-bogo-{{ $offer->id }}"
                        data-message="{{ $offer->actions['can_leave']
                            ? translate('Want to leave this BOGO offer?')
                            : translate('Want to cancel this request?') }}">
                    {{ $offer->actions['can_leave'] ? translate('messages.Leave BOGO') : translate('Cancel request') }}
                </button>
            @endif

            @if($offer->locked_reason && ! array_filter($offer->actions))
                <p class="vpr-drawer__locked">{{ $offer->locked_reason }}</p>
            @endif
        @endif
    </div>

    @if($has_leave && ! $offer->actions['can_respond'] && $state !== 'admin_requested')
        <form action="{{ route('vendor.bogo-offer.leave', $offer->id) }}" method="post"
              id="drawer-leave-bogo-{{ $offer->id }}" class="d-none">
            @csrf @method('delete')
        </form>
    @endif
</div>
