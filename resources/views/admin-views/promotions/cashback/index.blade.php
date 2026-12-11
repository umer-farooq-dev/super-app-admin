@extends('layouts.admin.app')

@section('title',translate('Cashback offer'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/cashback-form.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/cashback-form.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps cbk">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/outline/cashback.svg')}}" alt="">
                </span>
                <span>
                    {{translate('Create cashback offer')}}
                </span>
            </h1>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-xl-8">
                <form id="cashback-submit" action="{{ route('admin.users.cashback.store') }}" method="POST">
                    @csrf
                    @include('admin-views.promotions.cashback.partials._form', [
                        'cashback' => null,
                        'submitLabel' => translate('messages.Submit'),
                        'submitIcon' => 'tio-checkmark-circle-outlined',
                    ])
                </form>
            </div>

            <div class="col-xl-4">
                @include('admin-views.promotions.cashback.partials._preview')
            </div>
        </div>

        <div class="row g-2">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header py-2 border-0">
                        <div class="search--button-wrapper">
                            @include('partials._table-head', [
                                'title'    => translate('Cashback list'),
                                'count'    => $cashbacks->total(),
                                'count_id' => 'itemCount',
                            ])
                            <form  class="search-form min--270">
                                <div class="input-group input--group">
                                    <input id="datatableSearch" type="search" name="search" value="{{ request()?->search }}" class="form-control" placeholder="{{ translate('messages.Ex') . ' : ' . translate('messages.Search by title') }}" aria-label="{{translate('Search')}}">
                                    <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                                </div>
                            </form>
                        </div>
                    </div>
                    @php($lifecycle_labels = ['running' => translate('messages.Running'), 'scheduled' => translate('messages.Scheduled'), 'ended' => translate('messages.Expired')])
                    <div class="table-responsive datatable-custom" id="table-div">
                        <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                            <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ translate('Cashback offer') }}</th>
                                <th class="border-0">{{ translate('Cashback') }}</th>
                                <th class="border-0">{{ translate('Conditions') }}</th>
                                <th class="border-0">{{ translate('Customers') }}</th>
                                <th class="border-0">{{ translate('Validity') }}</th>
                                <th class="border-0 col--numeric">{{ translate('Times used') }}</th>
                                <th class="border-0 text-center">{{ translate('messages.Status') }}</th>
                                <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                            </tr>
                            </thead>

                            <tbody id="set-rows">
                            @foreach($cashbacks as $bonus)
                                @php($starts = $bonus->start_date ? \Carbon\Carbon::parse($bonus->start_date)->startOfDay() : null)
                                @php($ends = $bonus->end_date ? \Carbon\Carbon::parse($bonus->end_date)->startOfDay() : null)
                                @php($today = \Carbon\Carbon::now()->startOfDay())
                                @php($lifecycle = $ends && $ends->lt($today) ? 'ended' : ($starts && $starts->gt($today) ? 'scheduled' : 'running'))
                                @php($customer_ids = json_decode($bonus->customer_id ?? '[]', true) ?: [])
                                <tr>
                                    <td>
                                        <span class="d-block text-title font-semibold max-w-200px text-truncate" title="{{ $bonus['title'] }}">{{ $bonus['title'] }}</span>
                                        <span class="d-block fs-12 text-muted">ID #{{ $bonus->id }}</span>
                                    </td>
                                    <td>
                                        @if($bonus['cashback_type'] == 'amount')
                                            <span class="d-block text-title font-semibold">{{ \App\CentralLogics\Helpers::format_currency($bonus['cashback_amount']) }}</span>
                                            <span class="d-block fs-12 text-muted">{{ translate('Flat amount') }}</span>
                                        @else
                                            <span class="d-block text-title font-semibold">{{ (float) $bonus['cashback_amount'] }}%</span>
                                            <span class="d-block fs-12 text-muted">
                                                @if($bonus['max_discount'] > 0)
                                                    {{ translate('Max') }}: {{ \App\CentralLogics\Helpers::format_currency($bonus['max_discount']) }}
                                                @else
                                                    {{ translate('Percentage') }}
                                                @endif
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="table-lines">
                                            <span class="table-lines__line">{{ translate('Minimum purchase') }}: <span class="table-lines__value">{{ \App\CentralLogics\Helpers::format_currency($bonus['min_purchase']) }}</span></span>
                                            <span class="table-lines__line">{{ translate('Per customer') }}: <span class="table-lines__value">{{ $bonus['same_user_limit'] }}</span></span>
                                        </div>
                                    </td>
                                    <td>
                                        @if(in_array('all', $customer_ids, true) || empty($customer_ids))
                                            <span class="text-title">{{ translate('All customers') }}</span>
                                        @else
                                            <span class="text-title">{{ translate('Selected customers') }}: <span class="font-semibold">{{ count($customer_ids) }}</span></span>
                                        @endif
                                    </td>
                                    <td data-order="{{ $ends }}">
                                        @if($starts || $ends)
                                            @php($days_to_end = $ends ? (int) $today->diffInDays($ends, false) : null)
                                            @php($days_to_start = $starts ? (int) $today->diffInDays($starts, false) : null)
                                            <span class="table-when{{ $lifecycle === 'ended' ? ' table-when--stale' : '' }}">
                                                <span class="table-when__day">{{ $starts ? \App\CentralLogics\Helpers::date_format($starts) : translate('messages.N/A') }} - {{ $ends ? \App\CentralLogics\Helpers::date_format($ends) : translate('messages.N/A') }}</span>
                                                <span class="table-when__ago">
                                                    @if($lifecycle === 'scheduled')
                                                        {{ $days_to_start === 1 ? translate('Starts tomorrow') : translate('Starts') . ' ' . $starts->diffForHumans($today, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}
                                                    @elseif($lifecycle === 'ended')
                                                        {{ $days_to_end === -1 ? translate('Ended yesterday') : translate('Ended') . ' ' . $ends->diffForHumans($today, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}
                                                    @elseif(is_null($days_to_end))
                                                        {{ translate('No limit') }}
                                                    @elseif($days_to_end === 0)
                                                        {{ translate('Ends today') }}
                                                    @elseif($days_to_end === 1)
                                                        {{ translate('Ends tomorrow') }}
                                                    @else
                                                        {{ translate('Ends') }} {{ $ends->diffForHumans($today, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}
                                                    @endif
                                                </span>
                                            </span>
                                        @else
                                            <span class="text-muted font-size-sm">{{ translate('No limit') }}</span>
                                        @endif
                                    </td>
                                    <td class="col--numeric" data-order="{{ $bonus['total_used'] }}">
                                        @if($bonus['total_used'])
                                            <span class="text-title font-semibold">{{ $bonus['total_used'] }}</span>
                                        @else
                                            <span class="fs-12 text-muted">{{ translate('Not used yet') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="status-toggle" data-status="{{ $bonus->status ? 1 : 0 }}">
                                            <label class="toggle-switch toggle-switch-sm" for="bonusCheckbox{{ $bonus->id }}">
                                                <input type="checkbox" id="bonusCheckbox{{ $bonus->id }}"
                                                       class="toggle-switch-input" data-status-toggle
                                                       data-url="{{ route('admin.users.cashback.status', [$bonus['id'], $bonus->status ? 0 : 1]) }}"
                                                       data-confirm-on="{{ translate('You want to switch this cashback on') }}"
                                                       data-confirm-off="{{ translate('You want to switch this cashback off') }}"
                                                       aria-label="{{ translate('messages.Status') }}"
                                                       {{ $bonus->status ? 'checked' : '' }}>
                                                <span class="toggle-switch-label">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                            <span class="status-toggle__text" aria-live="polite">
                                                {{ $bonus->status ? translate('messages.Active') : translate('messages.Inactive') }}
                                            </span>
                                        </div>
                                        <span class="cell-chips d-block mt-1">
                                            <span class="cell-chip">{{ $lifecycle_labels[$lifecycle] }}</span>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn action-btn action-btn--edit" href="{{ route('admin.users.cashback.edit', [$bonus['id']]) }}" title="{{ translate('messages.Edit cashback') }}"><i class="tio-edit"></i></a>
                                            <a class="btn action-btn action-btn--delete form-alert" href="javascript:" data-id="bonus-{{ $bonus['id'] }}" data-message="{{ translate('Want to delete this cashback?') }}" title="{{ translate('messages.Delete') }}"><i class="tio-delete-outlined"></i></a>
                                        </div>
                                        <form action="{{ route('admin.users.cashback.delete', [$bonus['id']]) }}" method="post" id="bonus-{{ $bonus['id'] }}" class="d-none">
                                            @csrf @method('delete')
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if(count($cashbacks) !== 0)
                    <hr>
                    @endif
                    <div class="page-area">
                        {!! $cashbacks->withQueryString()->links() !!}
                    </div>
                    @if(count($cashbacks) === 0)
                    <div class="empty--data">
                        <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                        <h5>
                            {{translate('No data found')}}
                        </h5>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="how-it-works">
        <div class="modal-dialog status-warning-modal">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">
                        <span aria-hidden="true" class="tio-clear"></span>
                    </button>
                </div>
                <div class="modal-body pb-5 pt-0">
                    <div class="single-item-slider owl-carousel">
                        <div class="item">
                            <div class="mb-20">
                                <div class="text-center">
                                    <img src="{{asset('/public/assets/admin/img/image_127.png')}}" alt="" class="mb-20">
                                    <h5 class="modal-title">{{translate('Wallet bonus is only applicable when a customer add fund to wallet via outside payment gateway!')}}</h5>
                                </div>
                                <ul>
                                    <li>
                                        {{ translate('Customers get a bonus on top of what they add, paid from the admin wallet.') }}
                                    </li>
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
@endsection

@push('script_2')
    @include('admin-views.promotions.cashback.partials._config', ['startsToday' => true])
@endpush
