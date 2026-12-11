@extends('layouts.admin.app')

@section('title',translate('New joining requests'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/outline/delivery-man.svg')}}" alt="">
                </span>
                <span>
                    {{translate('New joining requests')}}
                    <span class="badge badge-soft-dark ml-2" id="itemCount">{{ $deliveryMen->total() }}</span>
                </span>
            </h1>

            <div class="row">
                <div class="col-md-12">
                    <div class="js-nav-scroller hs-nav-scroller-horizontal mt-2">
                        <ul class="nav nav-tabs mb-3 border-0 nav--tabs nav--pills">
                            <li class="nav-item">
                                <a class="nav-link active" href="{{ route('admin.users.delivery-man.new') }}">{{translate('messages.Pending delivery man')}}</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="{{ route('admin.users.delivery-man.deny') }}">{{translate('messages.Denied Delivery Man')}}</a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper justify-content-end">
                    <form class="search-form min--260 mr-auto">
                        @if(request('zone_id'))
                            <input type="hidden" name="zone_id" value="{{ request('zone_id') }}">
                        @endif
                        <div class="input-group input--group">
                            <input id="datatableSearch_" type="search" name="search_by" class="form-control h--45px"
                                   placeholder="{{translate('Ex') . ': ' . translate('Deliveryman name, email or phone')}}"
                                   value="{{ request('search_by') }}" aria-label="{{translate('messages.Search')}}">
                            <button type="submit" class="btn btn--secondary h--45px"><i class="tio-search"></i></button>
                        </div>
                    </form>
                    @if(request('search_by'))
                        <a class="btn btn--primary ml-2"
                           href="{{ route('admin.users.delivery-man.new', array_filter(['zone_id' => request('zone_id')])) }}">
                            <i class="tio-refresh"></i> {{translate('messages.Reset')}}
                        </a>
                    @endif

                    @if(!auth('admin')?->user()?->zone_id)
                        <div class="min--200">
                            <select name="zone_id" class="form-control js-select2-custom set-filter" data-filter="zone_id"
                                    data-url="{{ url()->full() }}">
                                <option value="all">{{ translate('All zones') }}</option>
                                @foreach(\App\CentralLogics\Helpers::zones_dropdown() as $z)
                                    <option value="{{$z['id']}}" {{isset($zone) && $zone->id == $z['id']?'selected':''}}>
                                        {{$z['name']}}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>
            </div>

            <div class="table-responsive datatable-custom">
                <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table table--sticky-actions">
                    <thead class="thead-light">
                    <tr>
                        <th class="border-0">{{ translate('messages.Applicant') }}</th>
                        <th class="border-0">{{ translate('Contact information') }}</th>
                        <th class="border-0">{{ translate('messages.Zone') }}</th>
                        <th class="border-0">{{ translate('Job type') }}</th>
                        <th class="border-0">{{ translate('Vehicle') }}</th>
                        <th class="border-0">{{ translate('Identity') }}</th>
                        <th class="border-0">{{ translate('messages.Applied') }}</th>
                        <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                    </tr>
                    </thead>

                    <tbody id="set-rows">
                    @foreach($deliveryMen as $dm)
                        @php($waiting_days = $dm->created_at ? $dm->created_at->diffInDays(now()) : 0)
                        @php($identity_documents = is_array($dm->identity_image_full_url) ? count($dm->identity_image_full_url) : 0)
                        <tr>
                            <td>
                                <a class="table-rest-info max-w-400px min-w-220" href="{{ route('admin.users.delivery-man.preview', [$dm['id']]) }}">
                                    <img class="onerror-image" data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}"
                                    src="{{ $dm['image_full_url'] }}"
                                    alt="{{ $dm['f_name'] }} {{ $dm['l_name'] }}">
                                    <div class="info">
                                        <h5 class="text-hover-primary line--limit-2 text-wrap mb-0">{{ $dm['f_name'] . ' ' . $dm['l_name'] }}</h5>
                                        <span class="d-block fs-12 text-muted">ID #{{ $dm->id }}</span>
                                    </div>
                                </a>
                            </td>
                            <td>
                                <a class="d-block text-title deco-none" href="tel:{{ $dm['phone'] }}">{{ $dm['phone'] }}</a>
                                @if($dm['email'])
                                    <a class="d-block fs-12 text-muted deco-none max-w-200px text-truncate" href="mailto:{{ $dm['email'] }}" title="{{ $dm['email'] }}">{{ $dm['email'] }}</a>
                                @endif
                            </td>
                            <td>
                                <span class="text-title">{{ $dm->zone ? $dm->zone->name : translate('messages.Zone deleted') }}</span>
                            </td>
                            <td>
                                <span class="badge {{ $dm->earning == 1 ? 'badge-soft-info' : 'badge-soft-secondary' }}">
                                    {{ $dm->earning == 1 ? translate('Freelancer') : translate('Salary based') }}
                                </span>
                            </td>
                            <td>
                                @if($dm->vehicle)
                                    <span class="text-title">{{ $dm->vehicle->type }}</span>
                                @else
                                    <span class="text-muted font-size-sm">{{ translate('messages.N/A') }}</span>
                                @endif
                            </td>
                            <td>
                                @if($dm->identity_type)
                                    <span class="d-block text-title">{{ identity_type_label($dm->identity_type) }}</span>
                                    <span class="d-block fs-12 text-muted">
                                        {{ $dm->identity_number ?: translate('messages.N/A') }}@if($identity_documents) · {{ translate('Documents') }}: {{ $identity_documents }}@endif
                                    </span>
                                @else
                                    <span class="text-muted font-size-sm">{{ translate('messages.N/A') }}</span>
                                @endif
                            </td>
                            <td data-order="{{ $dm->created_at }}">
                                <span class="table-when{{ $waiting_days >= 3 ? ' table-when--stale' : '' }}">
                                    <span class="table-when__day">{{\App\CentralLogics\Helpers::date_format($dm->created_at)}}</span>
                                    <span class="table-when__ago" title="{{\App\CentralLogics\Helpers::time_date_format($dm->created_at)}}">
                                        {{ $dm->created_at?->diffForHumans() }}
                                    </span>
                                </span>
                            </td>
                            <td>
                                <div class="table-actions justify-content-center">
                                    <a class="btn action-pill action-pill--approve request-alert" href="javascript:"
                                       data-url="{{route('admin.users.delivery-man.application',[$dm['id'],'approved'])}}"
                                       data-message="{{translate('messages.You want to approve this application')}}">
                                        <i class="tio-checkmark-circle-outlined"></i>
                                        <span>{{ translate('Approve') }}</span>
                                    </a>
                                    <a class="btn action-pill action-pill--deny request-alert" href="javascript:"
                                       data-url="{{route('admin.users.delivery-man.application',[$dm['id'],'denied'])}}"
                                       data-message="{{translate('messages.You want to deny this application')}}">
                                        <i class="tio-clear-circle-outlined"></i>
                                        <span>{{ translate('Deny') }}</span>
                                    </a>

                                    <span class="table-actions__sep" aria-hidden="true"></span>

                                    <a class="btn action-btn action-btn--view" href="{{ route('admin.users.delivery-man.preview', [$dm['id']]) }}"
                                       title="{{ translate('messages.View') }}" aria-label="{{ translate('messages.View') }}">
                                        <i class="tio-visible-outlined"></i>
                                    </a>
                                    <a class="btn action-btn action-btn--edit" href="{{route('admin.users.delivery-man.edit',[$dm['id']])}}"
                                       title="{{translate('Edit')}}" aria-label="{{translate('Edit')}}">
                                        <i class="tio-edit"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
                @if(count($deliveryMen) !== 0)
                <hr>
                @endif
                <div class="page-area">
                    {!! $deliveryMen->withQueryString()->links() !!}
                </div>
                @if(count($deliveryMen) === 0)
                <div class="empty--data">
                    <img src="{{asset('/public/assets/admin/svg/illustrations/sorry.svg')}}" alt="">
                    @if(request('search_by') || request('zone_id', 'all') !== 'all')
                        <h5>{{translate('messages.No application matches these filters.')}}</h5>
                        <p class="text-muted font-size-sm">{{translate('messages.Clear the search or pick another zone to see more applications.')}}</p>
                    @else
                        <h5>{{translate('messages.No one is waiting to join.')}}</h5>
                        <p class="text-muted font-size-sm">{{translate('messages.Applications appear here as soon as someone applies to deliver.')}}</p>
                    @endif
                </div>
                @endif
        </div>
    </div>

@endsection

@push('script_2')
    <script src="{{asset('public/assets/admin')}}/js/view-pages/deliveryman-new-denied-list.js"></script>
    <script>
        "use strict";
        function request_alert(url, message) {
            Swal.fire({
                title: '{{translate('messages.Are you sure?')}}',
                text: message,
                type: 'warning',
                showCancelButton: true,
                cancelButtonColor: 'default',
                confirmButtonColor: '#FC6A57',
                cancelButtonText: '{{translate('messages.No')}}',
                confirmButtonText: '{{translate('messages.Yes')}}',
                reverseButtons: true
            }).then((result) => {
                if (result.value) {
                    location.href = url;
                }
            })
        }
    </script>
@endpush
