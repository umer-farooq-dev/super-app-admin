@extends('layouts.admin.app')

@section('title', translate('Offline payment methods'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/offline-payment.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/offline-payment.css')) }}">
@endpush

@section('content')
    @php
        $active_status = in_array($status, ['active', 'inactive'], true) ? $status : 'all';
        $status_tabs = [
            'all' => translate('All'),
            'active' => translate('Active'),
            'inactive' => translate('Inactive'),
        ];
        $field_label = fn ($name) => ucwords(str_replace('_', ' ', $name));
    @endphp

    <div class="content container-fluid tps ofp">
        @include('admin-views.business-settings.partials._payment-method-head')

        @if ($offline_payment_enabled)
            <div class="tps-note tps-note--info mb-3">
                <i class="tio-info-outined"></i>
                <div>
                    <p class="mb-1">{{ translate('In this section, you can add offline payment methods to make them available as offline payment options for the customers') }}</p>
                    <p>{{ translate('To use offline payments, you need to set up at least one offline payment method') }}</p>
                </div>
            </div>
        @else
            <div class="tps-note tps-note--warn ofp-note mb-3">
                <i class="tio-warning-outlined"></i>
                <p>{{ translate('Offline payment is turned off, so customers do not see these methods at checkout.') }}</p>
                <a href="{{ route('admin.business-settings.business-setup', ['tab' => 'payment']) }}" class="btn btn-sm btn--primary ofp-note__action">
                    <i class="tio-settings-outlined"></i> {{ translate('Payment setup') }}
                </a>
            </div>
        @endif

        <div class="card" id="offline-method-list" data-ajax-region
             data-ajax-url="{{ url()->full() }}"
             data-ajax-links=".ofp-status-tabs .nav-link, .page-link, .list-reset-search"
             data-ajax-forms=".search-form"
             data-ajax-history="true">
            <ul class="nav nav-tabs flex-wrap tabs-inner border-0 nav--tabs px-3 pt-3 ofp-status-tabs">
                @foreach ($status_tabs as $tab_key => $tab_label)
                    <li class="nav-item">
                        <a class="nav-link {{ $active_status === $tab_key ? 'active' : '' }}"
                           href="{{ route('admin.business-settings.offline', array_filter(['status' => $tab_key === 'all' ? null : $tab_key, 'search' => request('search')])) }}">
                            {{ $tab_label }} <span class="badge">{{ $status_counts[$tab_key] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    @include('partials._table-head', [
                        'title' => translate('Offline payment methods'),
                        'count' => $methods->total(),
                        'count_id' => 'itemCount',
                    ])
                    <form class="search-form">
                        <div class="input-group input--group">
                            <input type="search" name="search" value="{{ request('search') }}" class="form-control"
                                   placeholder="{{ translate('Search by payment method name') }}"
                                   aria-label="{{ translate('Search by payment method name') }}">
                            @if ($active_status !== 'all')
                                <input type="hidden" name="status" value="{{ $active_status }}">
                            @endif
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if (request()->filled('search'))
                        <a class="btn btn--reset list-reset-search" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}">
                            <i class="tio-refresh"></i> {{ translate('Reset') }}
                        </a>
                    @endif
                    <a href="{{ route('admin.business-settings.offline.new') }}" class="btn btn--primary">
                        <i class="tio-add-circle"></i> {{ translate('Add new method') }}
                    </a>
                </div>
            </div>

            <div class="table-responsive datatable-custom">
                <table class="table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--wrap-head w-100 table--sticky-actions">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('Payment method name') }}</th>
                            <th>{{ translate('Payment information') }}</th>
                            <th>{{ translate('Required Information from Customer') }}</th>
                            <th>{{ translate('Last updated') }}</th>
                            <th class="text-center">{{ translate('Status') }}</th>
                            <th class="text-center">{{ translate('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($methods as $method)
                            @php($touched_at = $method->updated_at ?? $method->created_at)
                            <tr>
                                <td>
                                    <div class="ofp-method">
                                        <span class="ofp-method__mark" aria-hidden="true">{{ mb_substr(trim($method->method_name), 0, 1) }}</span>
                                        <span class="ofp-method__text">
                                            <span class="ofp-method__name">{{ $method->method_name }}</span>
                                            <span class="ofp-method__id">#{{ $method->id }}</span>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="table-lines ofp-info">
                                        @foreach ($method->method_fields ?? [] as $field)
                                            <span class="table-lines__line line--limit-2" title="{{ $field_label($field['input_name']) }}: {{ $field['input_data'] }}">
                                                {{ $field_label($field['input_name']) }}:
                                                <span class="table-lines__value">{{ $field['input_data'] }}</span>
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td>
                                    <div class="ofp-inputs">
                                        @foreach ($method->method_informations ?? [] as $input)
                                            <span class="ofp-input {{ empty($input['is_required']) ? 'ofp-input--optional' : '' }}"
                                                  @if (filled($input['customer_placeholder'] ?? null)) title="{{ $input['customer_placeholder'] }}" @endif>
                                                {{ $field_label($input['customer_input']) }}
                                                @if (empty($input['is_required']))
                                                    <span class="ofp-input__flag">{{ translate('Optional') }}</span>
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td>
                                    @if ($touched_at)
                                        <span class="table-when">
                                            <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($touched_at) }}</span>
                                            <span class="table-when__ago" title="{{ \App\CentralLogics\Helpers::time_date_format($touched_at) }}">{{ $touched_at->diffForHumans() }}</span>
                                        </span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <div class="status-toggle" data-status="{{ $method->status ? 1 : 0 }}">
                                        <label class="toggle-switch toggle-switch-sm" for="offlineMethodStatus{{ $method->id }}">
                                            <input type="checkbox" id="offlineMethodStatus{{ $method->id }}"
                                                   class="toggle-switch-input" data-status-toggle data-url-fixed
                                                   data-url="{{ route('admin.business-settings.offline.status', ['id' => $method->id]) }}"
                                                   data-title="{{ $method->method_name }}"
                                                   data-confirm-on="{{ translate('By enabling this payment method, customers can securely pay with their account.') }}"
                                                   data-confirm-off="{{ translate('By disabling this payment method, customers cannot use it to pay.') }}"
                                                   data-label-on="{{ translate('Active') }}"
                                                   data-label-off="{{ translate('Inactive') }}"
                                                   data-ajax-refresh="[data-ajax-region]"
                                                   aria-label="{{ translate('Status') }}"
                                                   {{ $method->status ? 'checked' : '' }}>
                                            <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                        </label>
                                        <span class="status-toggle__text" aria-live="polite">{{ $method->status ? translate('Active') : translate('Inactive') }}</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="btn--container justify-content-center">
                                        <a class="btn action-btn action-btn--edit" title="{{ translate('Edit') }}"
                                           href="{{ route('admin.business-settings.offline.edit', ['id' => $method->id]) }}">
                                            <i class="tio-edit"></i>
                                        </a>
                                        <a class="btn action-btn action-btn--delete form-alert" href="javascript:" title="{{ translate('Delete') }}"
                                           data-id="delete-method-{{ $method->id }}"
                                           data-title="{{ translate('Do you want to delete this payment method?') }}"
                                           data-message="{{ translate('Deleting this payment method will permanently remove its data.') }} {{ translate('This cannot be undone.') }}"
                                           data-image-url="{{ asset('public/assets/admin/img/modal/delete.png') }}"
                                           data-confirm-btn="{{ translate('Yes, delete') }}">
                                            <i class="tio-delete-outlined"></i>
                                        </a>
                                        <form action="{{ route('admin.business-settings.offline.delete') }}" method="post" id="delete-method-{{ $method->id }}"
                                              data-ajax-form data-ajax-remove="closest:tr" data-ajax-refresh="[data-ajax-region]">
                                            @csrf
                                            <input type="hidden" name="id" value="{{ $method->id }}">
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @if ($methods->isEmpty())
                    <div class="empty--data">
                        <img src="{{ asset('public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                        <h5>{{ translate('No data found') }}</h5>
                        @if ($status_counts['all'] === 0)
                            <a href="{{ route('admin.business-settings.offline.new') }}" class="btn btn--primary mt-2">
                                <i class="tio-add-circle"></i> {{ translate('Add new method') }}
                            </a>
                        @endif
                    </div>
                @endif
            </div>

            @if (count($methods) !== 0)
                <hr>
            @endif
            <div class="page-area">
                {!! $methods->links() !!}
            </div>
        </div>
    </div>
@endsection
