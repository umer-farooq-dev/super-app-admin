@extends('layouts.admin.app')

@section('title',translate('Flash sales'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/outline/condition.svg')}}" alt="">
                </span>
                <span>
                    {{translate('messages.Flash sale setup')}}
                </span>
            </h1>
        </div>
        @php($language=\App\CentralLogics\Helpers::get_business_settings('language') ?? [])

        <div class="row g-3">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <form action="{{route('admin.flash-sale.store')}}" method="post">
                            @csrf
                            @if ($language)
                                    <ul class="nav nav-tabs mb-3 border-0">
                                        <li class="nav-item">
                                            <a class="nav-link lang_link active"
                                            href="#"
                                            id="default-link">{{translate('Default')}}</a>
                                        </li>
                                        @foreach ($language as $lang)
                                            <li class="nav-item">
                                                <a class="nav-link lang_link"
                                                    href="#"
                                                    id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <div class="row">
                                        <div class="col-12">

                                            <div class="lang_form" id="default-form">
                                                <div class="form-group">
                                                    <label class="input-label"
                                                        for="default_title">{{ translate('messages.Title') }}
                                                        ({{translate('Default')}}) <span class="text-danger">*</span>
                                                    </label>
                                                    <input type="text" name="title[]" id="default_title"
                                                        class="form-control" maxlength="100" placeholder="{{ translate('messages.Ex') . ' : ' . translate('messages.new flash sale') }}"
                                                        required>
                                                </div>
                                                <input type="hidden" name="lang[]" value="default">
                                            </div>
                                        @foreach ($language as $lang)
                                            <div class="d-none lang_form"
                                                id="{{ $lang }}-form">
                                                <div class="form-group">
                                                    <label class="input-label"
                                                        for="{{ $lang }}_title">{{ translate('messages.Title') }}
                                                        ({{ strtoupper($lang) }})
                                                    </label>
                                                    <input type="text" maxlength="100" name="title[]" id="{{ $lang }}_title"
                                                        class="form-control" placeholder="{{ translate('messages.Ex') . ' : ' . translate('messages.new flash sale') }}">
                                                </div>
                                                <input type="hidden" name="lang[]" value="{{ $lang }}">
                                            </div>
                                        @endforeach
                                        </div>
                                        <div class="col-xl-6">
                                            <div class="form-group">
                                                <label class="input-label"
                                                    for="default_title">{{ translate('messages.discount Bearer') }}
                                                    <span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('messages.Define the cost amount you want to bear for this Flash Sale.') }} {{ translate('Total bear amount') }}: 100%">
                                                        <img src="{{asset('public/assets/admin/img/info-circle.svg')}}" alt="">
                                                    </span>
                                                </label>
                                            </div>
                                            <div class="row g-3 __bg-F8F9FC-card">
                                                <div class="col-lg-6">
                                                    <label class="form-label">{{ translate('admin') }}(%) <span class="text-danger">*</span></label>
                                                <input type="number"  min="{{\App\CentralLogics\Helpers::getDecimalPlaces() }}" step="{{\App\CentralLogics\Helpers::getDecimalPlaces() }}" max="100" name="admin_discount_percentage"
                                                        value=""
                                                        class="form-control" id="adminDiscount"
                                                        placeholder="{{ translate('Ex') . ' : 50' }}" required>
                                                </div>
                                                <div class="col-lg-6">
                                                    <label class="form-label">{{ translate('Store owner') }}(%) <span class="text-danger">*</span></label>
                                                <input type="number"  min="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}" step="{{ \App\CentralLogics\Helpers::getDecimalPlaces() }}" max="100" name="vendor_discount_percentage"
                                                        value=""
                                                        class="form-control" id="storeDiscount"
                                                        placeholder="{{ translate('Ex') . ' : 50' }}" required>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-xl-6">
                                            <div class="form-group">
                                                <label class="input-label"
                                                    for="default_title">{{ translate('messages.Validity') }}
                                                </label>
                                            </div>
                                            <div class="row g-3 __bg-F8F9FC-card">
                                                <div class="col-lg-6">
                                                    <div>
                                                        <label class="input-label" for="title">{{translate('Start date')}} <span class="text-danger">*</span></label>
                                                        <input type="datetime-local" id="from" class="form-control" required="" name="start_date">
                                                    </div>
                                                </div>
                                                <div class="col-lg-6">
                                                    <div>
                                                        <label class="input-label" for="title">{{translate('End date')}} <span class="text-danger">*</span></label>
                                                        <input type="datetime-local" id="to" class="form-control" required="" name="end_date">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                            @endif
                            <div class="btn--container justify-content-end mt-5">
                                <button type="reset" class="btn btn--reset"><i class="tio-refresh"></i> {{translate('messages.Reset')}}</button>
                                <button type="submit" class="btn btn--primary"><i class="tio-checkmark-circle-outlined"></i> {{translate('messages.Submit')}}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12">
                @php($lifecycle_labels = ['running' => translate('messages.Running'), 'scheduled' => translate('messages.Scheduled'), 'ended' => translate('messages.Ended')])
                <div class="card" id="flash-sale-list" data-ajax-region
                    data-ajax-url="{{ url()->full() }}"
                    data-ajax-links=".page-link, .list-reset-search"
                    data-ajax-forms=".search-form">
                    <div class="card-header py-2 border-0">
                        <div class="search--button-wrapper">
                            @include('partials._table-head', [
                                'title'    => translate('messages.Flash sale list'),
                                'count'    => $flash_sales->total(),
                                'count_id' => 'itemCount',
                            ])
                            <form class="search-form">
                                <div class="input-group input--group">
                                    <input id="datatableSearch_" value="{{ request()?->search ?? null }}" type="search" name="search" class="form-control"
                                            placeholder="{{translate('Ex') . ' : ' . translate('flash sale title')}}" aria-label="{{ translate('messages.Search') }}">
                                    <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                                </div>
                            </form>
                            @if(request()->input('search'))
                            <a class="btn btn--primary ml-2 list-reset-search" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{translate('messages.Reset')}}</a>
                            @endif
                        </div>
                    </div>
                    <div class="table-responsive datatable-custom">
                        <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                            <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ translate('Flash sale') }}</th>
                                <th class="border-0">{{ translate('messages.Schedule') }}</th>
                                <th class="border-0">{{ translate('Ends on') }}</th>
                                <th class="border-0">{{ translate('Discount bearer') }}</th>
                                <th class="border-0 col--numeric">{{ translate('Active products') }}</th>
                                <th class="border-0 text-center">{{ translate('Publish') }}</th>
                                <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                            </tr>
                            </thead>

                            <tbody id="set-rows">
                            @foreach($flash_sales as $flash_sale)
                                @php($starts = $flash_sale->start_date)
                                @php($ends = $flash_sale->end_date)
                                @php($lifecycle = $ends ? ($ends->isPast() ? 'ended' : ($starts && $starts->isFuture() ? 'scheduled' : 'running')) : null)
                                @php($days_left = $ends ? (int) \Carbon\Carbon::now()->startOfDay()->diffInDays($ends->copy()->startOfDay(), false) : null)
                                <tr>
                                    <td>
                                        <a href="{{ route('admin.flash-sale.add-product', [$flash_sale['id']]) }}" class="d-block text-title font-semibold text-hover-primary max-w-200px text-truncate" title="{{ $flash_sale['title'] }}">{{ $flash_sale['title'] }}</a>
                                        <span class="d-block fs-12 text-muted">ID #{{ $flash_sale->id }}</span>
                                    </td>
                                    <td>
                                        @if($starts && $ends)
                                            <span class="d-block text-title">{{ \App\CentralLogics\Helpers::date_format($starts) }} - {{ \App\CentralLogics\Helpers::date_format($ends) }}</span>
                                            <span class="d-block fs-12 text-muted text-uppercase">{{ \App\CentralLogics\Helpers::time_format($starts) }} - {{ \App\CentralLogics\Helpers::time_format($ends) }}</span>
                                        @else
                                            <span class="text-muted font-size-sm">{{ translate('messages.N/A') }}</span>
                                        @endif
                                    </td>
                                    <td data-order="{{ $ends }}">
                                        @if($ends)
                                            <span class="table-when{{ $lifecycle === 'ended' ? ' table-when--stale' : '' }}">
                                                <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($ends) }}</span>
                                                <span class="table-when__ago">
                                                    @if($lifecycle === 'ended')
                                                        {{ $days_left === 0 ? translate('Ended') . ' ' . $ends->diffForHumans() : ($days_left === -1 ? translate('Ended yesterday') : translate('Ended') . ' ' . $ends->copy()->startOfDay()->diffForHumans(\Carbon\Carbon::now()->startOfDay(), \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW)) }}
                                                    @elseif($days_left === 0)
                                                        {{ translate('Ends today') }}
                                                    @elseif($days_left === 1)
                                                        {{ translate('Ends tomorrow') }}
                                                    @else
                                                        {{ translate('Ends') }} {{ $ends->copy()->startOfDay()->diffForHumans(\Carbon\Carbon::now()->startOfDay(), \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}
                                                    @endif
                                                </span>
                                            </span>
                                        @else
                                            <span class="text-muted font-size-sm">{{ translate('messages.N/A') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="table-lines">
                                            <span class="table-lines__line">{{ translate('Admin') }}: <span class="table-lines__value">{{ (float) $flash_sale->admin_discount_percentage }}%</span></span>
                                            <span class="table-lines__line">{{ translate('Store owner') }}: <span class="table-lines__value">{{ (float) $flash_sale->vendor_discount_percentage }}%</span></span>
                                        </div>
                                    </td>
                                    <td class="col--numeric" data-order="{{ $flash_sale->active_products_count }}">
                                        <span class="d-block text-title font-semibold">{{ $flash_sale->active_products_count }}</span>
                                        @if($flash_sale->products_count)
                                            <span class="d-block fs-12 text-muted">{{ translate('Total') }}: {{ $flash_sale->products_count }}</span>
                                        @else
                                            <span class="d-block fs-12 text-muted">{{ translate('No product added yet') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="status-toggle" data-status="{{ $flash_sale->is_publish ? 1 : 0 }}">
                                            <label class="toggle-switch toggle-switch-sm" for="is_publish-{{ $flash_sale['id'] }}">
                                                <input type="checkbox" id="is_publish-{{ $flash_sale['id'] }}"
                                                       class="toggle-switch-input" data-status-toggle
                                                       data-url="{{ route('admin.flash-sale.publish', [$flash_sale['id'], $flash_sale->is_publish ? 0 : 1]) }}"
                                                       data-confirm-on="{{ translate('Publishing shows this flash sale to customers and hides every other flash sale in this module.') }}"
                                                       data-confirm-off="{{ translate('Hiding removes every store and product in this flash sale from customer view.') }}"
                                                       data-label-on="{{ translate('messages.Published') }}"
                                                       data-label-off="{{ translate('messages.Hidden') }}"
                                                       data-ajax-refresh="#flash-sale-list"
                                                       aria-label="{{ translate('Publish') }}"
                                                       {{ $flash_sale->is_publish ? 'checked' : '' }}>
                                                <span class="toggle-switch-label">
                                                    <span class="toggle-switch-indicator"></span>
                                                </span>
                                            </label>
                                            <span class="status-toggle__text" aria-live="polite">
                                                {{ $flash_sale->is_publish ? translate('messages.Published') : translate('messages.Hidden') }}
                                            </span>
                                        </div>
                                        @if($lifecycle)
                                            <span class="cell-chips d-block mt-1">
                                                <span class="cell-chip">{{ $lifecycle_labels[$lifecycle] }}</span>
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="table-actions justify-content-center">
                                            <a class="btn action-pill action-pill--approve" href="{{ route('admin.flash-sale.add-product', [$flash_sale['id']]) }}"><i class="tio-add"></i> {{ translate('Add product') }}</a>
                                            <span class="table-actions__sep" aria-hidden="true"></span>
                                            <a class="btn action-btn action-btn--edit" href="{{ route('admin.flash-sale.edit', [$flash_sale['id']]) }}" title="{{ translate('Edit') }}"><i class="tio-edit"></i></a>
                                            <a class="btn action-btn action-btn--delete form-alert" href="javascript:" data-id="flash_sale-{{ $flash_sale['id'] }}" data-message="{{ translate('Want to delete this flash sale?') }}" title="{{ translate('messages.Delete') }}"><i class="tio-delete-outlined"></i></a>
                                        </div>
                                        <form action="{{ route('admin.flash-sale.delete', [$flash_sale['id']]) }}" method="post" id="flash_sale-{{ $flash_sale['id'] }}">
                                            @csrf @method('delete')
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if(count($flash_sales) !== 0)
                    <hr>
                    @endif
                    <div class="page-area">
                        {!! $flash_sales->links() !!}
                    </div>
                    @if(count($flash_sales) === 0)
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

@endsection

@push('script_2')
    <script src="{{asset('public/assets/admin')}}/js/view-pages/flash-sale-index.js"></script>
@endpush
