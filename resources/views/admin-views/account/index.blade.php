@extends('layouts.admin.app')

@section('title',translate('messages.Collect cash transaction'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/cash.css') }}?v=1.1">
@endpush

@section('content')

@php
    // When the Rental/Service addon is published, cash can be collected from providers too.
    $isProviderContext = addon_published_status('Rental') || addon_published_status('Service');
    $storeSlashProvider = $isProviderContext ? translate('messages.Store') . '/' . translate('messages.Provider') : translate('messages.Store');
    $ride_on = addon_published_status('RideShare');

    // Literal maps, never translate($at['from_type']) — a variable inside
    // translate() writes whatever it is handed into the language file (§8).
    $source_labels = [
        'store' => translate('messages.vendor'),
        'deliveryman' => translate('Deliveryman'),
        'rider' => translate('Rider'),
    ];
    $source_icons = [
        'store' => 'tio-shop-outlined',
        'deliveryman' => 'tio-user-outlined',
        'rider' => 'tio-bike',
    ];

    // `ref` mixes two things: free text an admin typed, and three constants the
    // app itself writes (see VendorService / DeliveryManWalletService). Map the
    // constants to real sentences; print anything else verbatim, because a
    // variable inside translate() writes it into the language file (§8).
    $creator_labels = [
        'admin' => translate('messages.admin'),
        'store' => translate('messages.vendor'),
        'deliveryman' => translate('Deliveryman'),
        'rider' => translate('Rider'),
    ];

    $ref_labels = [
        'store_collect_cash_payments' => translate('messages.Vendor cash collection'),
        'deliveryman_collect_cash_payments' => translate('Deliveryman cash collection'),
        'rider_collect_cash_payments' => translate('messages.Rider cash collection'),
    ];

    $from_store = $summary['store'] ?? null;
    $from_dm = $summary['deliveryman'] ?? null;
    $from_rider = $summary['rider'] ?? null;

    $tiles = [
        [
            'icon' => 'tio-money', 'tone' => 'in',
            'value' => \App\CentralLogics\Helpers::format_currency((float) $summary->sum('amount')),
            'label' => translate('messages.Collected all time'),
        ],
        [
            'icon' => 'tio-shop-outlined',
            'value' => \App\CentralLogics\Helpers::format_currency((float) ($from_store?->amount ?? 0)),
            'label' => translate('messages.From vendors'),
        ],
        [
            'icon' => 'tio-user-outlined', 'tone' => 'info',
            'value' => \App\CentralLogics\Helpers::format_currency((float) ($from_dm?->amount ?? 0)),
            'label' => translate('From deliverymen'),
        ],
    ];
    // The tile only makes sense while RideShare is published; the strip is
    // auto-fit, so dropping it reflows the rest on its own.
    if ($ride_on) {
        $tiles[] = [
            'icon' => 'tio-bike', 'tone' => 'out',
            'value' => \App\CentralLogics\Helpers::format_currency((float) ($from_rider?->amount ?? 0)),
            'label' => translate('messages.From riders'),
        ];
    }
@endphp

<div class="content container-fluid csh">
    <div class="page-header">
        <h1 class="page-header-title">
            <span class="page-header-icon">
                <img src="{{asset('public/assets/admin/img/outline/collect-cash.svg')}}" alt="">
            </span>
            <span>
                {{ translate('messages.Collect cash transaction') }}
                <span class="badge badge-soft-dark ml-2" id="itemCount">{{ $account_transaction->total() }}</span>
            </span>
        </h1>
    </div>

    @include('admin-views.cash.partials._summary-strip')

    {{-- The composer. It is the thing this screen exists for, so it says what
         it does rather than being an unlabelled card of inputs. --}}
    <form action="{{ route('admin.transactions.account-transaction.store') }}" method="post" id="add_transaction" class="csh-form">
        @csrf
        <div class="csh-form__head">
            <span class="csh-form__icon"><i class="tio-money"></i></span>
            <span class="csh-form__text">
                <span class="csh-form__title">{{ translate('messages.Record a cash collection') }}</span>
                <span class="csh-form__subtitle">{{ translate('messages.Pick who handed the cash over, then enter what you received. The balance beside the amount shows what they are still holding.') }}</span>
            </span>
        </div>

        <div class="csh-form__body">
            <div class="row g-3">
                <div class="col-lg-4 col-sm-6">
                    <div class="form-group mb-0">
                        <label class="form-label" for="type">{{ translate('messages.Collect from') }}</label>
                        <select name="type" id="type" class="form-control">
                            <option value="deliveryman">{{ translate('Deliveryman') }}</option>
                            @if($ride_on)
                                <option value="rider">{{ translate('Rider') }}</option>
                            @endif
                            {{-- Still posted as `store`: the column's label, not a claim about
                                 which table the id belongs to. A rental or service provider is one
                                 of the vendor's stores, so their cash is collected here as well. --}}
                            <option value="store">{{ translate('messages.vendor') }}</option>
                        </select>
                    </div>
                </div>
                <div class="col-lg-4 col-sm-6">
                    <div class="form-group mb-0">
                        <label class="form-label" for="store">{{ translate('messages.vendor') }}</label>
                        <select id="store" name="vendor_id" data-placeholder="{{ translate('Select vendor') }}" class="form-control" disabled></select>
                    </div>
                </div>
                <div class="col-lg-4 col-sm-6">
                    <div class="form-group mb-0">
                        <label class="form-label" for="deliveryman">{{ translate('Deliveryman') }}</label>
                        <select id="deliveryman" name="deliveryman_id" data-placeholder="{{ translate('Select deliveryman') }}" class="form-control"></select>
                    </div>
                </div>
                @if($ride_on)
                    <div class="col-lg-4 col-sm-6">
                        <div class="form-group mb-0">
                            <label class="form-label" for="rider">{{ translate('Rider') }}</label>
                            <select id="rider" name="rider_id" data-placeholder="{{ translate('messages.Select rider') }}" class="form-control" disabled></select>
                        </div>
                    </div>
                @endif
                <div class="col-lg-4 col-sm-6">
                    <div class="form-group mb-0">
                        <label class="form-label" for="method">{{ translate('messages.Payment method') }}</label>
                        <input class="form-control" type="text" name="method" id="method" required maxlength="191" placeholder="{{ translate('messages.Ex') }}: {{ translate('messages.Card') }}">
                    </div>
                </div>
                <div class="col-lg-4 col-sm-6">
                    <div class="form-group mb-0">
                        <label class="form-label" for="ref">{{ translate('messages.reference') }}</label>
                        <input class="form-control" type="text" name="ref" id="ref" maxlength="191">
                    </div>
                </div>
                <div class="col-lg-4 col-sm-6">
                    <div class="form-group mb-0">
                        <label class="form-label" for="amount">
                            {{ translate('Amount') }} {{ \App\CentralLogics\Helpers::currency_symbol() }}
                            <span class="input-label-secondary" id="account_info" aria-live="polite"></span>
                        </label>
                        <input class="form-control" type="number" min=".01" step="0.01" name="amount" id="amount" max="999999999999.99" placeholder="{{ translate('messages.Ex') }}: 1000">
                    </div>
                </div>
            </div>
        </div>

        <div class="csh-form__foot">
            <button class="btn btn--reset" type="reset" id="reset_btn"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
            <button class="btn btn--primary" type="submit"><i class="tio-money"></i> {{ translate('messages.Collect cash') }}</button>
        </div>
    </form>

    <div class="card">
        <div class="card-header py-2 border-0">
            <div class="search--button-wrapper">
                @include('partials._table-head', [
                    'title' => translate('Transaction history'),
                    'count' => $account_transaction->total(),
                    'count_id' => 'transactionCount',
                ])

                <form class="search-form theme-style">
                    <div class="input-group input--group">
                        <input id="datatableSearch" name="search" type="search" class="form-control h--40px"
                               placeholder="{{ translate('Ex') }}: {{ translate('messages.reference') }}"
                               value="{{ request('search') }}" aria-label="{{ translate('Search') }}">
                        <button type="submit" class="btn btn--secondary h--40px"><i class="tio-search"></i></button>
                    </div>
                </form>

                @if(request()->filled('search'))
                    <a href="{{ route('admin.transactions.account-transaction.index') }}" class="btn btn--reset ml-2">
                        <i class="tio-refresh"></i> {{ translate('messages.Reset') }}
                    </a>
                @endif

                @include('admin-views.cash.partials._export-dropdown', [
                    'export_route' => 'admin.transactions.account-transaction.export',
                ])
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive datatable-custom">
                <table id="datatable" class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('messages.Transaction ID') }}</th>
                            <th>{{ translate('messages.Collect from') }}</th>
                            <th>{{ translate('Type') }}</th>
                            <th>{{ translate('messages.Payment method') }}</th>
                            <th>{{ translate('Received at') }}</th>
                            <th class="col--numeric">{{ translate('Amount') }}</th>
                            <th>{{ translate('messages.reference') }}</th>
                            <th class="text-center">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody id="set-rows">
                        @foreach($account_transaction as $at)
                            @php
                                // `from_type` decides which relation to read, never the relation's
                                // own truthiness: all three hang off the same `from_id`, so a
                                // deliveryman row would happily resolve whichever vendor shares
                                // that id.
                                $is_store = $at->from_type === 'store';
                                $is_dm = $at->from_type === 'deliveryman';
                                $is_rider = $ride_on && $at->from_type === 'rider';
                                $source = $is_store ? $at->vendor : ($is_dm ? $at->deliveryman : ($is_rider ? $at->rider : null));
                                $source_url = $source
                                    ? ($is_store
                                        ? route('admin.users.vendor.view', [$source->id])
                                        : ($is_dm
                                            ? route('admin.users.delivery-man.preview', [$source->id])
                                            : route('admin.users.rider.preview', [$source->id])))
                                    : null;
                                // A vendor is a person like the other two payees, so one expression
                                // now names all three.
                                $source_name = trim(($source?->f_name ?? '').' '.($source?->l_name ?? ''));
                            @endphp
                            <tr>
                                <td><span class="csh-id">#{{ $at->id }}</span></td>
                                <td>
                                    @include('admin-views.cash.partials._payee-cell', [
                                        'payee_url' => $source_url,
                                        'payee_avatar' => $source?->image_full_url,
                                        'payee_name' => $source_name,
                                        'payee_sub' => $source?->phone,
                                        'payee_store' => $is_store,
                                        'payee_gone' => translate('No data found'),
                                    ])
                                </td>
                                <td>
                                    <span class="csh-type csh-type--{{ $at->from_type }}">
                                        <i class="{{ $source_icons[$at->from_type] ?? 'tio-user-outlined' }}"></i>
                                        {{ $source_labels[$at->from_type] ?? $at->from_type }}
                                    </span>
                                </td>
                                <td>
                                    <span class="csh-method"><i class="tio-credit-card"></i> {{ $at->method }}</span>
                                </td>
                                <td>
                                    <span class="csh-when">
                                        {{ \App\CentralLogics\Helpers::time_date_format($at->created_at) }}
                                        @if(filled($at->created_by))
                                            <span class="csh-when__by">{{ translate('messages.Recorded by') }}: {{ $creator_labels[$at->created_by] ?? $at->created_by }}</span>
                                        @endif
                                    </span>
                                </td>
                                <td class="col--numeric">
                                    <span class="csh-amount csh-amount--in">{{ \App\CentralLogics\Helpers::format_currency($at['amount']) }}</span>
                                </td>
                                <td>
                                    @if(isset($ref_labels[$at->ref]))
                                        <span class="csh-ref csh-ref--none">{{ $ref_labels[$at->ref] }}</span>
                                    @elseif(filled($at->ref))
                                        <span class="csh-ref" title="{{ $at->ref }}">{{ $at->ref }}</span>
                                    @else
                                        <span class="csh-ref csh-ref--none">{{ translate('messages.No reference') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--container justify-content-center">
                                        <a href="javascript:;"
                                           data-id="{{ $at->id }}"
                                           data-payment_method="{{ $at->method }}"
                                           data-ref="{{ $ref_labels[$at->ref] ?? $at->ref }}"
                                           data-amount="{{ \App\CentralLogics\Helpers::format_currency($at['amount']) }}"
                                           data-date="{{ \App\CentralLogics\Helpers::time_date_format($at->created_at) }}"
                                           data-recorded_by="{{ filled($at->created_by) ? ($creator_labels[$at->created_by] ?? $at->created_by) : '' }}"
                                           data-type="{{ $at->from_type == 'deliveryman' ? translate('Deliveryman information') : ($at->from_type == 'rider' ? translate('Rider information') : ($storeSlashProvider . ' ' . translate('Information'))) }}"
                                           data-source="{{ $at->from_type }}"
                                           data-source_label="{{ $source_labels[$at->from_type] ?? $at->from_type }}"
                                           data-source_icon="{{ $source_icons[$at->from_type] ?? 'tio-user-outlined' }}"
                                           data-avatar="{{ $source?->image_full_url }}"
                                           data-profile="{{ $source_url }}"
                                           data-phone="{{ $source?->phone }}"
                                           data-address="{{ $is_store ? $source?->address : $source?->last_location?->location }}"
                                           data-latitude="{{ $is_store ? $source?->latitude : $source?->last_location?->latitude }}"
                                           data-longitude="{{ $is_store ? $source?->longitude : $source?->last_location?->longitude }}"
                                           data-name="{{ $source_name !== '' ? $source_name : translate('No data found') }}"
                                           class="btn btn-sm action-btn action-btn--view withdraw-info-show"
                                           title="{{ translate('View details') }}">
                                            <i class="tio-visible-outlined"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @if(count($account_transaction) === 0)
                    @include('admin-views.cash.partials._empty', [
                        'empty_title' => translate('messages.No transaction found'),
                        'empty_body' => request()->filled('search')
                            ? translate('messages.Nothing matches this search. Try another name or reference.')
                            : translate('messages.Cash you collect appears here the moment it is recorded above.'),
                    ])
                @endif
            </div>
        </div>

        <div class="page-area">
            {!! $account_transaction->links() !!}
        </div>
    </div>
</div>

<div class="sidebar-wrap csh">
    <div class="withdraw-info-sidebar-overlay"></div>
    <aside class="withdraw-info-sidebar" role="dialog" aria-modal="true" aria-labelledby="csh-panel-title">
        <div class="csh-panel__head">
            <span class="csh-panel__icon" aria-hidden="true"><i class="tio-receipt-outlined"></i></span>
            <div class="csh-panel__titles">
                <h2 class="csh-panel__title" id="csh-panel-title">{{ translate('Account transaction information') }}</h2>
                <span class="csh-panel__sub">{{ translate('messages.Transaction ID') }}: #<span id="csh-id"></span></span>
            </div>
            <button type="button" class="csh-panel__close withdraw-info-hide" aria-label="{{ translate('Close') }}">
                <i class="tio-clear"></i>
            </button>
        </div>

        <div class="csh-panel__body">
            <div class="csh-panel__hero">
                <span class="csh-panel__status"><i class="tio-checkmark-circle"></i> {{ translate('messages.Collected') }}</span>
                <span class="csh-panel__amount-value" id="csh-amount"></span>
                <span class="csh-panel__hero-meta"><i class="tio-time"></i> <span id="csh-date"></span></span>
            </div>

            <section class="csh-panel__section">
                <h3 class="csh-panel__section-title">{{ translate('messages.Transaction') }}</h3>
                <dl class="csh-panel__list">
                    <div>
                        <dt>{{ translate('messages.Payment method') }}</dt>
                        <dd><span class="csh-method"><i class="tio-credit-card"></i> <span id="csh-method"></span></span></dd>
                    </div>
                    <div>
                        <dt>{{ translate('messages.Received at') }}</dt>
                        <dd id="csh-date-full"></dd>
                    </div>
                    <div id="csh-by-row">
                        <dt>{{ translate('messages.Recorded by') }}</dt>
                        <dd id="csh-by"></dd>
                    </div>
                    <div>
                        <dt>{{ translate('messages.reference') }}</dt>
                        <dd id="csh-ref"></dd>
                    </div>
                </dl>
            </section>

            <section class="csh-panel__section">
                <h3 class="csh-panel__section-title" id="csh-subject"></h3>
                <div class="csh-panel__payee">
                    <img class="csh-panel__avatar onerror-image" id="csh-avatar" alt=""
                         src="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                         data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}">
                    <div class="csh-panel__payee-text">
                        <span class="csh-panel__payee-name" id="csh-name"></span>
                        <span class="csh-type" id="csh-type"><i></i> <span></span></span>
                    </div>
                </div>
                <ul class="csh-panel__contact">
                    <li>
                        <i class="tio-call-talking-quiet" aria-hidden="true"></i>
                        <span class="csh-panel__contact-label">{{ translate('Phone') }}</span>
                        <a href="tel:" class="csh-panel__contact-value" id="csh-phone"></a>
                        <span class="csh-panel__contact-value csh-panel__empty" id="csh-phone-empty">{{ translate('Not set') }}</span>
                    </li>
                    <li>
                        <i class="tio-poi-outlined" aria-hidden="true"></i>
                        <span class="csh-panel__contact-label">{{ translate('Address') }}</span>
                        <span class="csh-panel__contact-value" id="csh-address"></span>
                        <a id="csh-map" class="csh-panel__map" target="_blank" rel="noopener">
                            <i class="tio-map-outlined"></i> {{ translate('View map') }}
                        </a>
                    </li>
                </ul>
            </section>
        </div>

        <div class="csh-panel__foot">
            <button type="button" class="btn btn--reset withdraw-info-hide">
                <i class="tio-clear"></i> {{ translate('Close') }}
            </button>
            <a href="#" class="btn btn--primary" id="csh-profile">
                <i class="tio-visible-outlined"></i> {{ translate('View profile') }}
            </a>
        </div>
    </aside>
</div>
@endsection

@push('script_2')
<script>
    "use strict";
    $(document).on('click', '.withdraw-info-hide, .withdraw-info-sidebar-overlay', function () {
        $('.withdraw-info-sidebar, .withdraw-info-sidebar-overlay').removeClass('show');
    });

    $(document).on('keydown', function (event) {
        if (event.key === 'Escape') {
            $('.withdraw-info-sidebar, .withdraw-info-sidebar-overlay').removeClass('show');
        }
    });

    $(document).on('click', '.withdraw-info-show', function () {
        const $trigger = $(this);
        const read = (name) => ($trigger.attr('data-' + name) || '').trim();
        const notSet = '{{ translate('Not set') }}';

        $('#csh-id').text(read('id'));
        $('#csh-amount').text(read('amount'));
        $('#csh-date, #csh-date-full').text(read('date'));
        $('#csh-method').text(read('payment_method') || notSet);
        $('#csh-ref').text(read('ref') || '{{ translate('messages.No reference') }}');
        $('#csh-by').text(read('recorded_by'));
        $('#csh-by-row').toggle(read('recorded_by') !== '');

        $('#csh-subject').text(read('type'));
        $('#csh-name').text(read('name'));
        $('#csh-avatar').attr('src', read('avatar') || $('#csh-avatar').attr('data-onerror-image'));
        $('#csh-type').attr('class', 'csh-type csh-type--' + read('source'));
        $('#csh-type i').attr('class', read('source_icon'));
        $('#csh-type span').text(read('source_label'));

        const phone = read('phone');
        $('#csh-phone').text(phone).attr('href', 'tel:' + phone).toggle(phone !== '');
        $('#csh-phone-empty').toggle(phone === '');

        const lat = parseFloat(read('latitude'));
        const lng = parseFloat(read('longitude'));
        const hasPoint = !isNaN(lat) && !isNaN(lng) && (lat !== 0 || lng !== 0);
        $('#csh-address').text(read('address') || notSet);
        $('#csh-map').attr('href', hasPoint ? 'https://www.google.com/maps/search/?api=1&query=' + lat + ',' + lng : '#').toggle(hasPoint);

        const profile = read('profile');
        $('#csh-profile').attr('href', profile || '#').toggle(profile !== '');

        $('.withdraw-info-sidebar, .withdraw-info-sidebar-overlay').addClass('show');
    });
</script>

<script src="{{asset('public/assets/admin')}}/js/view-pages/account-index.js"></script>
<script>
    "use strict";

    $('#store').select2({
        ajax: {
            url: '{{ route('admin.users.vendor.dropdown') }}',
            data: function (params) {
                return {
                    q: params.term, // search term
                    page: params.page
                };
            },
            processResults: function (data) {
                return {
                results: data
                };
            },
            __port: function (params, success, failure) {
                var $request = $.ajax(params);

                $request.then(success);
                $request.fail(failure);

                return $request;
            }
        }
    });

    $('#deliveryman').select2({
        ajax: {
            url: '{{url('/')}}/admin/users/delivery-man/get-deliverymen',
            data: function (params) {
                return {
                    q: params.term, // search term
                    page: params.page
                };
            },
            processResults: function (data) {
                return {
                results: data
                };
            },
            __port: function (params, success, failure) {
                var $request = $.ajax(params);

                $request.then(success);
                $request.fail(failure);

                return $request;
            }
        }
    });

    $('#rider').select2({
        ajax: {
            url: '{{url('/')}}/admin/users/rider/get-deliverymen',
            data: function (params) {
                return {
                    q: params.term, // search term
                    page: params.page
                };
            },
            processResults: function (data) {
                return {
                results: data
                };
            },
            __port: function (params, success, failure) {
                var $request = $.ajax(params);

                $request.then(success);
                $request.fail(failure);

                return $request;
            }
        }
    });

    const vendorAccountUrl = @json(route('admin.transactions.account-transaction.account-data', ['accountType' => 'vendor', 'id' => '__account_id__']));
    const deliverymanAccountUrl = @json(route('admin.transactions.account-transaction.account-data', ['accountType' => 'deliveryman', 'id' => '__account_id__']));
    @if($ride_on)
        const riderAccountUrl = @json(route('admin.transactions.account-transaction.account-data', ['accountType' => 'rider', 'id' => '__account_id__']));
    @endif

    function clearAccountInfo() {
        $('#account_info').empty();
    }

    let accountInfoRequest = null;
    let accountInfoSequence = 0;

    function resetAccountInfo() {
        accountInfoSequence++;

        if (accountInfoRequest) {
            accountInfoRequest.abort();
            accountInfoRequest = null;
        }

        clearAccountInfo();
    }

    // Show the wallet's actual cash and lifetime earning, matching the labels beside the field.
    function showAccountInfo(data) {
        if (!data || data.cash_in_hand_formatted === undefined || data.total_earning_formatted === undefined) {
            clearAccountInfo();
            return;
        }

        $('#account_info').text(
            '{{translate('Cash in hand')}}: ' + data.cash_in_hand_formatted +
            ' · {{translate('messages.Total earning')}}: ' + data.total_earning_formatted
        );
    }

    function loadAccountInfo(urlTemplate, id) {
        resetAccountInfo();
        const requestSequence = accountInfoSequence;

        if (!id) {
            return;
        }

        accountInfoRequest = $.get({
            url: urlTemplate.replace('__account_id__', encodeURIComponent(id)),
            dataType: 'json',
            success: function (data) {
                if (requestSequence === accountInfoSequence) {
                    showAccountInfo(data);
                }
            },
            error: function (_xhr, status) {
                if (status !== 'abort' && requestSequence === accountInfoSequence) {
                    clearAccountInfo();
                }
            },
            complete: function () {
                if (requestSequence === accountInfoSequence) {
                    accountInfoRequest = null;
                }
            },
        });
    }

    $('#store').on('change', function() {
        loadAccountInfo(vendorAccountUrl, this.value);
    })

    $('#deliveryman').on('change', function() {
        loadAccountInfo(deliverymanAccountUrl, this.value);
    })

    @if($ride_on)
    $('#rider').on('change', function() {
        loadAccountInfo(riderAccountUrl, this.value);
    })
    @endif

    $('#type').on('change', resetAccountInfo);
    $('#reset_btn').on('click', resetAccountInfo);

    $('#add_transaction').on('submit', function (e) {
        e.preventDefault();
        var formData = new FormData(this);
        $.ajaxSetup({
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            }
        });
        $.post({
            url: '{{route('admin.transactions.account-transaction.store')}}',
            data: formData,
            cache: false,
            contentType: false,
            processData: false,
            success: function (data) {
                if (data.errors) {
                    for (var i = 0; i < data.errors.length; i++) {
                        toastr.error(data.errors[i].message, {
                            CloseButton: true,
                            ProgressBar: true
                        });
                    }
                } else {
                    toastr.success('{{translate('messages.Transaction saved')}}', {
                        CloseButton: true,
                        ProgressBar: true
                    });
                    setTimeout(function () {
                        location.href = '{{route('admin.transactions.account-transaction.index')}}';
                    }, 2000);
                }
            }
        });
    });
</script>
@endpush
