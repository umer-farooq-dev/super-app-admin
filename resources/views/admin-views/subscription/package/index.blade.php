@extends('layouts.admin.app')

@section('title',translate('Subscription packages'))

@section('subscription_index')
active
@endsection

@push('css_or_js')

@endpush

@section('content')



        @php
            $period_options = [
                'all' => translate('All'),
                'this_year' => translate('This year'),
                'this_month' => translate('This month'),
                'this_week' => translate('This week'),
            ];
            $current_period = request('statistics') ?: 'all';
            $tones = ['blue', 'violet', 'green', 'amber', 'teal', 'orange', 'red', 'slate'];
            $earning_total = (float) $package_sell_count->sum('transactions_sum_paid_amount');
            $earning_items = [];
            $earning_breakdown = [];
            foreach ($package_sell_count as $index => $item) {
                $key = 'package_' . $item->id;
                $earning_items[] = ['label' => $item->package_name, 'icon' => 'tio-crown-outlined', 'tone' => $tones[$index % count($tones)], 'key' => $key];
                $earning_breakdown[$key] = (float) $item->transactions_sum_paid_amount;
                $earning_breakdown[$key . '_percentage'] = $earning_total > 0 ? round($item->transactions_sum_paid_amount / $earning_total * 100, 1) : 0;
            }
        @endphp

        <div class="content container-fluid">
            <div class="page-header">
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/store.png') }}" alt="">
                    </span>
                    <span>
                        {{ translate('Subscription package list') }}
                        <span class="badge badge-soft-dark ml-2">{{ $packages->total() }}</span>
                    </span>
                </h1>
            </div>

            @if (addon_published_status('Rental') || addon_published_status('Service'))
            <ul class="nav nav-tabs border-0 nav--tabs nav--pills mb-4">
                <li class="nav-item">
                    <a class="nav-link {{ !in_array(request()->module, [1, 'rental', 'service']) ? 'active' : '' }}   " href="{{ route('admin.business-settings.subscriptionackage.index')  }}">{{ translate('All Module') }}</a>
                </li>

                @if (addon_published_status('Rental'))
                <li class="nav-item">
                    <a class="nav-link {{ in_array(request()->module, [1, 'rental']) ?'active' : '' }} " href="{{ route('admin.business-settings.subscriptionackage.index',['module'=> 'rental'])  }}">{{ translate('Rental module') }}</a>
                </li>
                @endif

                @if (addon_published_status('Service'))
                <li class="nav-item">
                    <a class="nav-link {{ request()->module == 'service' ?'active' : '' }} " href="{{ route('admin.business-settings.subscriptionackage.index',['module'=> 'service'])  }}">{{ translate('Service module') }}</a>
                </li>
                @endif
            </ul>
            @endif

                @if ($packages->total() > 0 || request()->has('search'))

                <section class="mdb-card mb-3">
                    <div class="mdb-card__head">
                        <div class="mdb-card__heading">
                            <span class="mdb-card__heading-icon mdb-tone--green"><i class="tio-money-vs"></i></span>
                            <div>
                                <h2 class="mdb-card__title">{{ translate('Overview') }}</h2>
                                <span class="fs-12 text-muted">{{ translate('See overview of all the packages earnings') }}</span>
                            </div>
                        </div>
                        <div class="mdb-segmented" role="radiogroup" aria-label="{{ translate('Overview') }}">
                            @foreach ($period_options as $value => $label)
                                <label>
                                    <input type="radio" name="statistics" value="{{ $value }}" class="set-filter sr-only" data-filter="statistics" data-url="{{ url()->full() }}" {{ $current_period === $value ? 'checked' : '' }}>
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <div class="mdb-card__body">
                        {{-- The total sits above the tiles as one strip rather than in a side column,
                             as on the expense report: beside the tiles a column card was mostly
                             empty and its amount wrapped the currency sign onto a line of its own. --}}
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="mdb-kpi mdb-kpi--action mdb-kpi--wide mdb-tone--blue">
                                    <span class="mdb-kpi__top">
                                        <span class="mdb-kpi__icon"><i class="tio-money-vs"></i></span>
                                    </span>
                                    <span class="mdb-kpi__label">{{ translate('Total earnings') }}</span>
                                    <span class="mdb-kpi__value">{{ \App\CentralLogics\Helpers::format_currency($earning_total) }}</span>
                                    <span class="mdb-kpi__actions mdb-kpi__foot">
                                        <span>{{ translate('Subscription packages') }}:</span>
                                        <span class="mdb-delta mdb-delta--flat">{{ number_format(count($earning_items)) }}</span>
                                    </span>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="mdb-statuses mdb-statuses--fluid">
                                    @foreach ($earning_items as $item)
                                        @include('admin-views.report.partials._earning-share-tile', ['item' => $item, 'breakdown' => $earning_breakdown])
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
                <div class="card">
                    <div class="card-header border-0 px-3 py-2">
                        <div class="search--button-wrapper">
                            <form class="search-form mr-auto">
                                <input type="hidden" value="{{ request()->module }}"  name="module"  >
                                <div class="input--group input-group input-group-merge input-group-flush">
                                    <input class="form-control" value="{{ request()?->search }}" type="search" placeholder="{{ translate('Search by name') }}" name="search">
                                    <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                                </div>
                            </form>
                            <div class="hs-unfold">
                                <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                                    href="javascript:;"
                                    data-hs-unfold-options="{
                                        &quot;target&quot;: &quot;#usersExportDropdown&quot;,
                                        &quot;type&quot;: &quot;css-animation&quot;
                                    }"
                                    data-hs-unfold-target="#usersExportDropdown" data-hs-unfold-invoker="">
                                    <i class="tio-download-to mr-1"></i> {{ translate('Export') }}
                                </a>

                                <div id="usersExportDropdown"
                                    class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right hs-unfold-content-initialized hs-unfold-css-animation animated hs-unfold-reverse-y hs-unfold-hidden">

                                    <span class="dropdown-header">{{ translate('Download options') }}</span>
                                    <a id="export-excel" class="dropdown-item"
                                        href="{{ route('admin.business-settings.subscriptionackage.packageExport', array_merge(request()->query(), ['export_type' => 'excel'])) }}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                                            src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                            alt="Image Description">
                                        Excel
                                    </a>
                                    <a id="export-csv" class="dropdown-item"
                                        href="{{ route('admin.business-settings.subscriptionackage.packageExport', array_merge(request()->query(), ['export_type' => 'csv'])) }}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                                            src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}"
                                            alt="Image Description">
                                        CSV
                                    </a>

                                </div>
                            </div>
                            <a href="{{ route('admin.business-settings.subscriptionackage.create',[ 'module' => in_array(request()->module, [1, 'rental']) ? 'rental' : (request()->module == 'service' ? 'service' : 'all') ]) }}" class="btn btn--primary border-0"><i class="tio-add"></i> {{translate('Add subscription Package')}}</a>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-borderless middle-align __txt-14px">
                                <thead class="thead-light white--space-false">
                                    <th class="border-top border-bottom">{{translate('Package name')}}</th>
                                    <th class="border-top border-bottom col--numeric">{{translate('messages.Pricing')}}</th>
                                    <th class="border-top border-bottom">{{translate('messages.Duration') }}</th>
                                    <th class="border-top border-bottom text-center">{{translate('Current subscriber')}} </th>
                                    <th class="border-top border-bottom">{{translate('messages.Status')}}</th>
                                    <th class="border-top border-bottom text-center">{{translate('messages.actions')}}</th>
                                </thead>
                                <tbody>

                                    @foreach ($packages as $package)
                                    <tr>
                                        <td>
                                            <div title="{{ $package->package_name }}" class="text-title">  <a class="text-dark" href="{{route('admin.business-settings.subscriptionackage.show',[$package['id']])}}">{{ Str::limit($package->package_name, 20, '...')   }}</a> </div>
                                        </td>
                                        <td class="col--numeric text-title">{{ \App\CentralLogics\Helpers::format_currency($package->price) }}</td>
                                        <td>
                                            <div class="text-title">{{$package->validity}} {{ translate('days') }}</div>
                                        </td>
                                        <td>
                                            <div class="text-title text-center">{{$package->current_subscribers_count ?? 0}}</div>
                                        </td>
                                        <td>
                                                <label class="toggle-switch toggle-switch-sm" for="stocksCheckbox{{$package->id}}">
                                                    <input type="checkbox" data-ajax="false" data-url="{{route('admin.business-settings.subscriptionackage.status',[$package->id,$package->status?0:1])}}" data-message="{{translate('Do you want to activate this package?')}}"
                                                    class="toggle-switch-input {{$package->status?'status_change_alert':'status_change_alert_reenable'}}  " data-package_id="{{$package->id}}" data-package_name="{{$package->package_name}}" id="stocksCheckbox{{$package->id}}" {{$package->status?'checked':''}}>
                                                    <span class="toggle-switch-label">
                                                        <span class="toggle-switch-indicator"></span>
                                                    </span>
                                                </label>
                                        </td>
                                        <td>
                                            <div class="btn--container justify-content-center">
                                                <a class="btn action-btn action-btn--edit" href="{{ route('admin.business-settings.subscriptionackage.edit',$package->id) }}">
                                                    <i class="tio-edit"></i>
                                                </a>
                                                <a class="btn action-btn action-btn--view" href="{{route('admin.business-settings.subscriptionackage.show',[$package['id']])}}">
                                                    <i class="tio-visible-outlined"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if(count($packages) !== 0)
                        <hr>
                        @endif
                        <div class="page-area">
                            {!! $packages->withQueryString()->links() !!}
                        </div>
                        @if(count($packages) === 0)
                        <div class="empty--data">
                            <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="public">
                            <h5>
                                {{translate('No data found')}}
                            </h5>
                        </div>
                        @endif
                    </div>
                </div>

                @else

                <div class="card">
                    <div class="card-body text-center py-5">
                        <div class="max-w-542 mx-auto py-sm-5 py-4">
                            <img class="mb-4" src="{{asset('/public/assets/admin/img/empty-subscription.svg')}}" alt="img">
                            <h4 class="mb-3">{{translate('Create Subscription Plan')}}</h4>
                            @if ( in_array(request()->module, [1, 'rental', 'service']))
                                <p class="mb-4">
                                    {{translate('Add subscription packages so providers have more options to join.')}}<br>
                                </p>
                                <a href="{{ route('admin.business-settings.subscriptionackage.create',[ 'module' => in_array(request()->module, [1, 'rental']) ? 'rental' : 'service']) }}" class="btn btn--primary border-0"><i class="tio-add"></i> {{translate('Add subscription Package')}}</a>
                            @else
                                <p class="mb-4">
                                    {{translate('Add subscription packages so stores have more options to join.')}}<br>
                                </p>
                                <a href="{{ route('admin.business-settings.subscriptionackage.create',[ 'module' => 'all' ]) }}" class="btn btn--primary border-0"><i class="tio-add"></i> {{translate('Add subscription Package')}}</a>
                            @endif
                        </div>
                    </div>
                </div>
                @endif


    </div>

<div class="modal fade" id="status-chage-deactive">
    <div class="modal-dialog modal-dialog-centered status-warning-modal">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">
                    <span aria-hidden="true" class="tio-clear"></span>
                </button>
            </div>
            <div class="modal-body pb-5 pt-0">
                <div class="max-349 mx-auto mb-20">
                    <div>
                        <div class="text-center">
                            <img src="{{asset('/public/assets/admin/img/subscription-plan/package-status-disable.png')}}" class="mb-20">
                            <h5 class="modal-title" id="toggle-title"></h5>
                        </div>
                        <div class="text-center" id="toggle-message">
                            <h3>{{ translate('Are you sure you want to off the status?') }}</h3>
                            @if ( in_array(request()->module, [1, 'rental', 'service']))
                            <p>{{ translate('You are deactivating a subscription package. Choose whether to move all providers to another plan or let them decide.') }}</p>
                        </div>
                    </div>
                    <div class="btn--container justify-content-center">
                        <a href="#" data-toggle="tooltip" data-placement="bottom" title="{{ translate('Providers will be subscribed until their package expires') }}"  id="status_change_now" class="btn btn-outline-primary min-w-120" >
                            <i class="tio-checkmark-circle-outlined"></i> {{translate("Allow Provider to Change")}}
                        </a>


                            @else

                            <p>{{ translate('You are about to deactivate a subscription package. Either switch all store plans or let stores choose. Select an option below to proceed.') }}</p>
                        </div>
                    </div>
                    <div class="btn--container justify-content-center">
                        <a href="#" data-toggle="tooltip" data-placement="bottom" title="{{ translate('Stores will be subscribed untill their package expires') }}"  id="status_change_now" class="btn btn-outline-primary min-w-120" >
                            <i class="tio-checkmark-circle-outlined"></i> {{translate("Allow Store to Change")}}
                        </a>

                            @endif





                        <button type="button"  class="btn btn--primary min-w-120  shift_package"  data-dismiss="modal" ><i class="tio-sync"></i> {{translate('Switch Plan')}}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="status-chage-active">
    <div class="modal-dialog modal-dialog-centered status-warning-modal">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">
                    <span aria-hidden="true" class="tio-clear"></span>
                </button>
            </div>
            <div class="modal-body pb-5 pt-0">
                <div class="max-349 mx-auto mb-20">
                    <div>
                        <div class="text-center">
                            <img src="{{asset('/public/assets/admin/img/subscription-plan/tick.png')}}" class="mb-20">
                            <h5 class="modal-title" id="toggle-title"></h5>
                        </div>
                        <div class="text-center" id="toggle-message">
                            <h3>{{ translate('Are you sure you want to ON the status?') }}</h3>
                            @if ( in_array(request()->module, [1, 'rental', 'service']))
                            <p>{{ translate('This package will be available for the providers.') }}</p>

                            @else

                            <p>{{ translate('This package will be available for the stores.') }}</p>
                            @endif
                        </div>
                    </div>
                    <div class="btn--container justify-content-center">
                        <button type="button"  class="btn btn--cancel min-w-120 "  data-dismiss="modal" ><i class="tio-clear"></i> {{translate('Close')}}</button>
                        <a href="#"  id="status_change_now2" class="btn btn--primary  min-w-120" >
                            <i class="tio-toggle-on"></i> {{translate("Active now")}}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="shift_package">
    <div class="modal-dialog modal-dialog-centered status-warning-modal">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">
                    <span aria-hidden="true" class="tio-clear"></span>
                </button>
            </div>
            <form action="{{ route('admin.business-settings.subscriptionackage.switchPlan') }}" method="post">
                @csrf
                <input type="hidden" name="turn_off_package_id" id="turn_off_package_id">
            <div class="modal-body pb-5 pt-0">
                <div class="max-349 mx-auto mb-20">
                    <div>
                        <div class="text-center">
                            <img src="{{asset('/public/assets/admin/img/subscription-plan/package-status-disable.png')}}" class="mb-20">
                            <h5 class="modal-title" id="toggle-title"></h5>
                        </div>
                        <div class="text-center" id="toggle-message">
                            <h3>{{ translate('Switch existing business plan.') }}</h3>
                            <div class="form-group">
                                <label class="input-label text-capitalize"> <span  id="package_name"  class="badge badge-secondary"></span> </label>
                                <label class="input-label text-capitalize mt-2 mb-2">{{ translate('Select Business Plan') }} </label>
                                    <select class="form-control js-select2-custom  " name="package_id">
                                        <option value="" selected > {{translate('Select a package') }}</option>
                                        <option value="commission"  > {{translate('Commission base') }}</option>
                                        @foreach ($packages as $package)
                                        @if ($package->status == 1)
                                            <option class="show_all" id="package_{{ $package->id }}" value="{{ $package->id }}"> {{$package->package_name }}</option>
                                        @endif
                                        @endforeach
                                    </select>
                                </div>
                        </div>
                    </div>
                    <div class="btn--container justify-content-center">

                        <button type="submit"  class="btn btn--primary min-w-120 "><i class="tio-sync"></i> {{translate('Switch & Turn Of The Status')}}</button>
                    </div>
                </div>
            </div>
        </form>
        </div>
    </div>
</div>

@endsection

@push('script_2')
<script>
     "use strict";
        $(document).on("click", ".status_change_alert", function (e) {
            let url = $(this).data('url');
            let package_name = $(this).data('package_name');
            $('.show_all').removeAttr("hidden");
            $('#package_'+$(this).data('package_id')).attr("hidden","true");
            $('#status_change_now').attr("href",url);
            $('#turn_off_package_id').val($(this).data('package_id')) ;
            $('#package_name').text(package_name);

            e.preventDefault();
            $('#status-chage-deactive').modal('show');
        });
        $(document).on("click", ".status_change_alert_reenable", function (e) {
            e.preventDefault();
            let url = $(this).data('url');
            $('#status_change_now2').attr("href",url);
            $('#status-chage-active').modal('show');
        });



        $(document).on("click", ".shift_package", function () {
            $('#status-chage-deactive').modal('hide');
            $('#shift_package').modal('show');
        });

        $(function () {
            $('.js-select2-custom').select2({
                templateResult: function(option) {
                    if(option.element && (option.element).hasAttribute('hidden')){
                        return null;
                    }
                        return option.text;
                    }
            });
        });

</script>
@endpush

