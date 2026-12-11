@php($comparison_features = array_values(array_filter([
    $comparison_show_pos ? ['label' => translate('messages.POS'), 'on' => (bool) $comparison_package->pos] : null,
    ['label' => translate('Mobile app'), 'on' => (bool) $comparison_package->mobile_app],
    ['label' => translate('messages.Chatting options'), 'on' => (bool) $comparison_package->chat],
    ['label' => translate('Review section'), 'on' => (bool) $comparison_package->review],
    $comparison_show_self_delivery ? ['label' => translate('messages.Self delivery'), 'on' => (bool) $comparison_package->self_delivery] : null,
])))

<article class="spm-plan is-{{ $comparison_state }}">
    <span class="spm-plan__badge">
        <i class="{{ $comparison_state === 'current' ? 'tio-checkmark-circle' : 'tio-sync' }}"></i>
        {{ $comparison_state === 'current' ? translate('Current plan') : translate('Selected plan') }}
    </span>
    <h3 class="spm-plan__name">{{ $comparison_package->package_name }}</h3>
    <div class="spm-plan__price">
        <span class="spm-plan__amount">{{ \App\CentralLogics\Helpers::format_currency($comparison_package->price) }}</span>
        <span class="spm-plan__period">/ {{ $comparison_package->validity }} {{ translate('messages.days') }}</span>
    </div>
    <ul class="spm-plan__features">
        <li class="spm-feat">
            <i class="tio-checkmark-circle" aria-hidden="true"></i>
            @if ($comparison_package->max_order == 'unlimited')
                <span>{{ $comparison_is_rental ? translate('Unlimited trips') : ($comparison_is_service ? translate('Unlimited bookings') : translate('Unlimited orders')) }}</span>
            @else
                <span>{{ $comparison_package->max_order }} {{ $comparison_is_rental ? translate('messages.Trips') : ($comparison_is_service ? translate('messages.Bookings') : translate('messages.Orders')) }}</span>
            @endif
        </li>
        <li class="spm-feat">
            <i class="tio-checkmark-circle" aria-hidden="true"></i>
            @if ($comparison_package->max_product == 'unlimited')
                <span>{{ $comparison_is_service ? translate('Unlimited service uploads') : translate('messages.Unlimited uploads') }}</span>
            @else
                <span>{{ $comparison_package->max_product }} {{ $comparison_is_service ? translate('Service uploads') : translate('messages.uploads') }}</span>
            @endif
        </li>
        @foreach ($comparison_features as $comparison_feature)
            <li class="spm-feat {{ $comparison_feature['on'] ? '' : 'is-off' }}">
                <i class="{{ $comparison_feature['on'] ? 'tio-checkmark-circle' : 'tio-clear-circle' }}" aria-hidden="true"></i>
                <span>{{ $comparison_feature['label'] }}</span>
                <span class="sr-only">{{ $comparison_feature['on'] ? translate('Included') : translate('Not included') }}</span>
            </li>
        @endforeach
    </ul>
</article>
