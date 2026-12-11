@php
    $tiles = [
        [
            'group' => 'status',
            'value' => 'active',
            'icon' => 'tio-checkmark-circle-outlined',
            'color' => 'text-success',
            'label' => translate('messages.Active'),
            'count' => $summary['active'],
        ],
        [
            'group' => 'status',
            'value' => 'inactive',
            'icon' => 'tio-invisible',
            'color' => 'text-secondary',
            'label' => translate('messages.Inactive'),
            'count' => $summary['inactive'],
        ],
    ];

    if ($has_stock) {
        $tiles[] = [
            'group' => 'stock',
            'value' => 'out',
            'icon' => 'tio-warning-outlined',
            'color' => 'text-danger',
            'label' => translate('Out of stock'),
            'count' => $summary['out_of_stock'],
        ];
    }

    $tiles[] = [
        'group' => 'flag',
        'value' => 'discounted',
        'icon' => 'tio-label-outlined',
        'color' => 'text-warning',
        'label' => translate('messages.On discount'),
        'count' => $summary['discounted'],
    ];

    $tiles[] = [
        'group' => 'flag',
        'value' => 'never_ordered',
        'icon' => 'tio-shopping-cart-outlined',
        'color' => 'text-info',
        'label' => translate('messages.Never ordered'),
        'count' => $summary['never_ordered'],
    ];
@endphp

@php($tile_count = count($tiles))

<div class="card mb-3">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="card h-100 border-0 bg-icon-primary rounded">
                    <div class="card-body text-center d-flex flex-column justify-content-center align-items-center">
                        <h2 class="cash--title mb-2" id="itemCount">{{ number_format($summary['total']) }}</h2>
                        <p class="fs-14 text-title {{ $summary['average_rating'] > 0 ? 'mb-20' : 'mb-0' }}">{{ translate('messages.Items in catalogue') }}</p>
                        @if($summary['average_rating'] > 0)
                            <div class="d-flex align-items-center justify-content-center flex-wrap gap-2 bg-white rounded px-4 py-2">
                                <span class="fs-14 text-title">{{ translate('Average rating') }}</span>
                                <strong class="fs-16 text-warning"><i class="tio-star"></i> {{ number_format($summary['average_rating'], 1) }}</strong>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="row g-3">
                    @foreach($tiles as $tile)
                        @php($active = in_array($tile['value'], $filters[$tile['group']]))
                        @php($group_query = $active
                            ? array_values(array_diff($filters[$tile['group']], [$tile['value']]))
                            : array_merge($filters[$tile['group']], [$tile['value']]))
                        <div class="{{ $loop->last && $tile_count % 2 ? 'col-12' : 'col-sm-6' }}">
                            <a class="resturant-card bg--secondary d-block h-100{{ $active ? ' is-active' : '' }}"
                               @if($active) aria-current="true" @endif
                               href="{{ request()->fullUrlWithQuery([$tile['group'] => $group_query ?: null, 'page' => null]) }}"
                               title="{{ $active ? translate('messages.Clear this filter') : translate('messages.Show only these items') }}">
                                <h4 class="title {{ $tile['color'] }}">{{ number_format($tile['count']) }}</h4>
                                <div class="subtitle">
                                    {{ $tile['label'] }}
                                    <i class="{{ $active ? 'tio-clear' : 'tio-filter-list' }} ml-1"></i>
                                </div>
                                <div class="resturant-icon w-45px max-w-1000 h-45px bg-white rounded-circle d-center min-w-45px">
                                    <i class="{{ $tile['icon'] }} fs-20 {{ $tile['color'] }}"></i>
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
