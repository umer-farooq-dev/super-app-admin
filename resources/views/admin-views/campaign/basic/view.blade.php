@extends('layouts.admin.app')

@section('title',translate('Campaign view'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title text-break">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/campaign.svg') }}" alt="">
                </span>
                <span>
                    {{$campaign->title}}
                </span>
            </h1>
        </div>

        <div class="card mb-20">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="bg-1079801A p-20 rounded h-100">
                            <div class="campaign-content-group">
                                <div class="upload-file_custom w-100">
                                    <div class="max-w-200px h-75px">

                                        <label class="upload-file__wrapper border-0 bg-white w-100 h-100 m-0">
                                            <div class="upload-file-textbox text-center">
                                                <img width="22" class="svg"
                                                        src="{{asset('public/assets/admin/img/document-upload.svg')}}"
                                                        alt="img">

                                            </div>
                                            <img class="upload-file-img" loading="lazy" src="{{ $campaign->image_full_url }}" alt=""
                                            >
                                        </label>
                                    </div>
                                    <div class="overlay show opacity--1">
                                        <div
                                            class="d-flex gap-1 justify-content-center align-items-center h-100">
                                            <a type="button" href="{{route('admin.campaign.edit',['basic',$campaign['id']])}}"
                                                    class="btn btn-outline-base d-center w-24px h-24px min-w-24px icon-btn ">
                                                <i class="tio-edit fs-14"></i>
                                            </a>
                                            <a type="button" class=" opacity--1 z-50 btn btn-outline-danger icon-btn d-center w-24px h-24px min-w-24px" data-toggle="modal"
                                                data-target="#confirmation-deletes-{{$campaign['id']}}" data-id="campaign-{{$campaign['id']}}"
                                                data-message="{{translate('Want to delete this item?')}}">
                                                <i class="tio-delete text-danger fs-14"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>



                                <div class="mt-12px">
                                    <h4 class="fs-16 mb-1">{{$campaign->title}}</h4>
                                    <p class="fs-14 see-more_pragraph" data-character="140">
                                        {{$campaign->description}}
                                        <span class="text-info see__moreBtn d-none text-underline">{{ translate('See more') }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="bg-1079801A p-20 rounded h-100">
                            <h4 class="mb-15 font-weight-normal fs-14">{{ config('module.current_module_type') === 'service' ? translate('messages.Select Provider for this campaign') : translate('messages.Select Store for this campaign') }}</h4>
                            <form action="{{route('admin.campaign.addstore',$campaign->id)}}" id="store-add-form" method="POST">
                                @csrf
                                <div class="d-flex flex-wrap gap-4 flex-column align-items-end">
                                    <div class="w-100">
                                        <select name="store_id" id="store_id" class="custom-select js-select2-custom form-control"
                                                data-url="{{route('admin.store.get-stores')}}"
                                                data-module-id="{{$campaign->module_id}}"
                                                data-exclude-ids="{{implode(',', $store_ids)}}">
                                            <option disabled selected    value=""> {{ config('module.current_module_type') === 'service' ? translate('Select provider') : translate('Select store') }}</option>
                                        </select>
                                    </div>
                                    <div class="mt-lg-2">
                                        <button type="submit" class="btn btn--primary font-weight-regular fs-14 h--45px"><i class="tio-add-circle"></i> {{ config('module.current_module_type') === 'service' ? translate('Add provider') : translate('messages.Add store') }}</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>



        <div class="card">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    <h5 class="card-title">
                        {{ config('module.current_module_type') === 'service' ? translate('Provider List') : translate('Store List') }}
                        <span class="badge badge-soft-dark ml-2" id="itemCount">{{ $stores->total() }}</span>
                    </h5>

                    <form class="search-form">
                        <div class="input-group input--group">
                            <input id="datatableSearch" type="search" name="search" value="{{ request()?->search ?? null }}" class="form-control" placeholder="{{ translate('messages.Ex') . ': ' . translate('Search by title') }}" aria-label="Search here">
                            <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                        </div>
                    </form>

                    @if(request()->input('search'))
                        <a class="btn btn--primary ml-2" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                    @endif

                    <div class="hs-unfold mr-2">
                        <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40" href="javascript:;"
                            data-hs-unfold-options='{
                                    "target": "#usersExportDropdown",
                                    "type": "css-animation"
                                }'>
                            <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                        </a>

                        <div id="usersExportDropdown"
                            class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                            <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                            <a class="dropdown-item" href="{{ route('admin.campaign.basic_campaign_store_export', ['id' => $campaign->id, 'type' => 'excel', 'search' => request()->search]) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin/svg/components/excel.svg') }}" alt="">
                                Excel
                            </a>
                            <a class="dropdown-item" href="{{ route('admin.campaign.basic_campaign_store_export', ['id' => $campaign->id, 'type' => 'csv', 'search' => request()->search]) }}">
                                <img class="avatar avatar-xss avatar-4by3 mr-2"
                                    src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}" alt="">
                                CSV
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive datatable-custom">
                    <table id="columnSearchDatatable"
                            class="font-size-sm table table-hover table-borderless table-thead-bordered table-nowrap table-align-middle card-table"
                            data-hs-datatables-options='{
                                "order": [],
                                "orderCellsTop": true,
                                "paging": false
                            }'>
                        <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ config('module.current_module_type') === 'service' ? translate('messages.Provider') : translate('messages.Store') }}</th>
                                <th class="border-0">{{translate('messages.owner')}}</th>
                                <th class="border-0">{{translate('Contact information')}}</th>
                                <th class="border-0">{{translate('Joining date')}}</th>
                                <th class="border-0">{{translate('messages.Status')}}</th>
                                <th class="border-0 text-center">{{translate('messages.Action')}}</th>
                            </tr>
                        </thead>

                        <tbody id="set-rows">
                        @foreach($stores as $key=>$store)
                            <tr>
                                <td>
                                    <a href="{{route('admin.store.view', $store->id)}}" class="table-rest-info" title="{{$store->name}}">
                                        <img class="img--60 rounded-circle onerror-image" width="40" src="{{ $store['logo_full_url'] }}" alt="{{ $store->name }}">
                                        <div class="info">
                                            <div class="text--title line--limit-1">{{ $store->name }}</div>
                                            <div class="font-light">ID: {{ $store->id }}</div>
                                        </div>
                                    </a>
                                </td>
                                <td>
                                    <span title="{{ $store->vendor->f_name.' '.$store->vendor->l_name }}" class="d-block text--title line--limit-1">
                                        {{ $store->vendor->f_name.' '.$store->vendor->l_name }}
                                    </span>
                                </td>
                                <td>
                                    <a href="mailto:{{ $store->email }}" class="d-block text--title line--limit-1">{{ $store->email }}</a>
                                    <a href="tel:{{ $store['phone'] }}" class="d-block font-light">{{ $store['phone'] }}</a>
                                </td>
                                <td>
                                    <span title="{{ \App\CentralLogics\Helpers::time_date_format($store->pivot->created_at ?? $campaign->created_at) }}">
                                        {{ \App\CentralLogics\Helpers::date_format($store->pivot->created_at ?? $campaign->created_at) }}
                                    </span>
                                </td>
                                @php($status = $store->pivot ? $store->pivot->campaign_status : translate('No data found'))
                                    <td class="text-capitalize">
                                        @if ($status == 'pending')
                                            <span class="badge badge-soft-info border-0">
                                                {{ translate('messages.Not approved') }}
                                            </span>
                                        @elseif($status == 'confirmed')
                                            <span class="badge badge-soft-success border-0">
                                                {{ translate('messages.confirmed') }}
                                            </span>
                                        @elseif($status == 'rejected')
                                            <span class="badge badge-soft-danger border-0">
                                                {{ translate('messages.rejected') }}
                                            </span>
                                        @else
                                            <span class="badge badge-soft-info border-0">
                                                {{ translate(str_replace('_', ' ', $status)) }}
                                            </span>
                                        @endif

                                    </td>
                                <td>
                                    @if ($store->pivot && $store->pivot->campaign_status == 'pending')
                                    <div class="btn--container justify-content-center">
                                        <a class="btn btn-sm btn--primary btn-outline-primary action-btn status-change-alert"
                                            data-url="{{ route('admin.campaign.store_confirmation', [$campaign->id, $store->id, 'confirmed']) }}" data-message="{{ (config('module.current_module_type') === 'service' ? translate('messages.You want to confirm this provider') : translate('messages.You want to confirm this store')) }}"
                                            class="toggle-switch-input" data-toggle="tooltip" data-placement="top" title="{{translate('Approve')}}">
                                            <i class="tio-done font-weight-bold"></i>
                                        </a>
                                        <a class="btn btn-sm btn--danger btn-outline-danger action-btn status-change-alert" href="javascript:"
                                            data-url="{{ route('admin.campaign.store_confirmation', [$campaign->id, $store->id, 'rejected']) }}" data-message="{{ config('module.current_module_type') === 'service' ? translate('messages.You want to reject this provider') : translate('messages.You want to reject this store') }}" data-toggle="tooltip" data-placement="top" title="{{translate('Deny')}}">
                                            <i class="tio-clear font-weight-bold"></i>
                                        </a>
                                        <div></div>
                                    </div>
                                    @elseif ($store->pivot && $store->pivot->campaign_status == 'rejected')

                                    <div class="btn--container justify-content-center">
                                        <a class="btn btn-sm btn--primary btn-outline-primary action-btn status-change-alert"
                                            data-url="{{ route('admin.campaign.store_confirmation', [$campaign->id, $store->id, 'confirmed']) }}" data-message="{{ (config('module.current_module_type') === 'service' ? translate('messages.You want to confirm this provider') : translate('messages.You want to confirm this store')) }}"
                                            class="toggle-switch-input" data-toggle="tooltip" data-placement="top" title="{{translate('Approve')}}">
                                            <i class="tio-done font-weight-bold"></i>
                                        </a>

                                    </div>
                                    @else
                                    <div class="btn--container justify-content-center">
                                        <a class="btn action-btn action-btn--delete form-alert" href="javascript:"
                                            data-id="campaign-{{$store->id}}" data-message="{{ config('module.current_module_type') === 'service' ? translate('messages.You want to remove this provider') : translate('messages.Want to remove store') }}" title="{{translate('messages.Delete campaign')}}"><i class="tio-delete-outlined"></i>
                                        </a>

                                        <form action="{{route('admin.campaign.remove-store',[$campaign->id, $store['id']])}}"
                                                        method="GET" id="campaign-{{$store->id}}">
                                            @csrf
                                        </form>
                                    </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if(count($stores) !== 0)
                <hr>
            @endif

            @if(count($stores) === 0)
                <div class="empty--data">
                    <img src="{{ asset('/public/assets/admin/svg/illustrations/sorry.svg') }}" alt="">
                    @if(request()->input('search'))
                        <h5>{{ translate('messages.No store matches your search.') }}</h5>
                        <p class="text-muted font-size-sm">{{ translate('Try a different spelling, or clear the search to see every store.') }}</p>
                    @else
                        <h5>{{ translate('messages.No store added to this campaign yet.') }}</h5>
                        <p class="text-muted font-size-sm">{{ translate('Use the form above to add a store to this campaign.') }}</p>
                    @endif
                </div>
            @endif

            <div class="page-area px-4 pb-3">
                {!! $stores->links() !!}
            </div>
        </div>
    </div>


        <div class="modal shedule-modal fade" id="confirmation-deletes-{{$campaign['id']}}" tabindex="-1" aria-labelledby="exampleModalLabel"
                                                    aria-hidden="true">
                                                    <div class="modal-dialog modal-dialog-centered">
                                                         <form action="{{route('admin.campaign.delete',[$campaign['id']])}}"  method="post" id="campaign-{{$campaign['id']}}">
                                                            @csrf @method('delete')
                                                            <div class="modal-content pb-2 max-w-500">
                                                                <div class="modal-header">
                                                                    <button type="button"
                                                                        class="close bg-modal-btn w-30px h-30 rounded-circle position-absolute right-0 top-0 m-2 z-2"
                                                                        data-dismiss="modal" aria-label="Close">
                                                                        <span aria-hidden="true">&times;</span>
                                                                    </button>
                                                                </div>
                                                                <div class="modal-body">
                                                                    <div class="text-center">
                                                                        <img src="{{asset('public/assets/admin/img/delete.png')}}" alt="icon" class="mb-20">
                                                                        <h3 class="mb-2 fs-18">{{ translate('Want to delete this campaign?') }}</h3>
                                                                        @if ( $campaign->stores_count > 0)
                                                                        <p class="mb-2 px-3 text-wrap">{{ translate('This campaign is already running, and') }}  {{ $campaign->stores_count }} {{ translate('of your stores have joined. If you delete it, those stores will be removed from the campaign.') }}</p>
                                                                        @else
                                                                        <p class="mb-2 px-3 text-wrap">{{ translate('Please confirm before deleting this campaign. This will permanently remove this from the campaign list.') }}</p>
                                                                        @endif

                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer justify-content-center border-0 pt-0 mb-1 gap-2">
                                                                    <button type="submit" class="btn min-w-120px btn-danger min-h-45px"><i class="tio-delete-outlined"></i> {{ translate('Yes, delete') }}</button>
                                                                    <button type="button" class="btn min-w-120px btn--reset min-h-45px" data-dismiss="modal"><i class="tio-clear-circle-outlined"></i> {{ translate('messages.Cancel') }}</button>
                                                                </div>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>




@endsection

@push('script_2')



    <script>
        "use strict";
        $(document).ready(function () {
            let $store = $('#store_id');

            if ($store.hasClass('select2-hidden-accessible')) {
                $store.select2('destroy');
            }

            $.HSCore.components.HSSelect2.init($store, {
                ajax: {
                    url: $store.data('url'),
                    delay: 250,
                    data: function (params) {
                        return {
                            q: params.term,
                            page: params.page,
                            module_id: $store.data('module-id'),
                            show_active: 1,
                            include_addon_providers: 1,
                            exclude_ids: String($store.data('exclude-ids') || '').split(',').filter(Boolean)
                        };
                    },
                    processResults: function (data) {
                        return { results: data };
                    }
                },
                templateResult: window.hsSelect2VerifiedTemplate,
                templateSelection: window.hsSelect2VerifiedTemplate
            });
        });

        $('.status-change-alert').on('click', function (event){
            let url = $(this).data('url');
            let message = $(this).data('message');
            event.preventDefault();
            Swal.fire({
                title: '{{ translate('Are you sure?') }}' ,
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
                    location.href=url;
                }
            })
        })
    </script>
@endpush
