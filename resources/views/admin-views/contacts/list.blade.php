@extends('layouts.admin.app')

@section('title',translate('Contact messages'))

@push('css_or_js')

@endpush

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{asset('public/assets/admin/img/email.png')}}" alt="">
                </span>
                <span>{{translate('messages.All message lists')}}</span>
            </h1>
        </div>
        <div class="row g-3">
            <div class="col-12">
                <div class="card">
                    <div class="card-header py-2 border-0">
                        <div class="search--button-wrapper">
                            <form class="search-form mr-auto">
                                <div class="input-group input--group">
                                    <input type="search" name="search" class="form-control"
                                        placeholder="{{ translate('Search by name, email or subject') }}" aria-label="{{ translate('messages.Search') }}" value="{{ request()?->search }}">
                                    <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                                </div>
                            </form>
                            @if(request()->input('search'))
                                <a class="btn btn--reset" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</a>
                            @endif

                            <div class="hs-unfold">
                                <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                                   href="javascript:"
                                   data-hs-unfold-options='{
                                                        "target": "#usersExportDropdown",
                                                        "type": "css-animation"
                                                    }'>
                                    <i class="tio-download-to mr-1"></i> {{ translate('messages.Export') }}
                                </a>

                                <div id="usersExportDropdown"
                                     class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                                    <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                                    <a id="export-excel" class="dropdown-item"
                                       href="{{route('admin.users.contact.exportList', ['type'=>'excel',request()->getQueryString()])}}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                                             src="{{ asset('public/assets/admin/svg/components/excel.svg') }}"
                                             alt="Image Description">
                                        Excel
                                    </a>
                                    <a id="export-csv" class="dropdown-item"
                                       href="{{route('admin.users.contact.exportList', ['type'=>'csv',request()->getQueryString()])}}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2"
                                             src="{{ asset('public/assets/admin/svg/components/placeholder-csv-format.svg') }}"
                                             alt="Image Description">
                                        CSV
                                    </a>
                                </div>
                            </div>


                        </div>


                    </div>
                    <div class="table-responsive datatable-custom">
                        <table id="columnSearchDatatable"
                               class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table"
                               data-hs-datatables-options='{
                                 "order": [],
                                 "orderCellsTop": true,
                                 "paging":false,
                                 "columnDefs":[{"targets":[-1],"orderable":false}]
                               }'>
                            <thead class="thead-light">
                            <tr>
                                <th class="border-0">{{ translate('sender') }}</th>
                                <th class="border-0">{{ translate('messages.Subject') }}</th>
                                <th class="border-0">{{ translate('Received') }}</th>
                                <th class="border-0">{{ translate('messages.Status') }}</th>
                                <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                            </tr>
                            </thead>

                            <tbody id="set-rows">
                            @foreach($contacts as $contact)
                                <tr>
                                    <td>
                                        <span class="d-block line--limit-1 max-w-220px {{ $contact->seen ? 'text-title' : 'text-title font-semibold' }}" title="{{ $contact['name'] }}">{{ $contact['name'] }}</span>
                                        <a class="d-block fs-12 text-muted text--hover line--limit-1 max-w-220px" href="mailto:{{ $contact['email'] }}" title="{{ $contact['email'] }}">{{ $contact['email'] }}</a>
                                        <small class="d-block text-muted">ID #{{ $contact['id'] }}</small>
                                    </td>
                                    <td>
                                        <div class="white--space-initial max-w-300px">
                                            <span class="d-block line--limit-1 {{ $contact->seen ? 'text-title' : 'text-title font-semibold' }}" title="{{ $contact['subject'] }}">{{ $contact['subject'] }}</span>
                                            <span class="d-block fs-12 text-muted line--limit-1" title="{{ $contact['message'] }}">{{ \Illuminate\Support\Str::limit($contact['message'], 80) }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="table-when">
                                            <span class="table-when__day">{{ \App\CentralLogics\Helpers::date_format($contact->created_at) }}</span>
                                            <span class="table-when__ago" title="{{ \App\CentralLogics\Helpers::time_date_format($contact->created_at) }}">{{ $contact->created_at->diffForHumans() }}</span>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="cell-chips">
                                            @if($contact->seen == 1)
                                                <span class="badge badge-soft-success">{{ translate('messages.Seen') }}</span>
                                            @else
                                                <span class="badge badge-soft-info">{{ translate('Not seen yet') }}</span>
                                            @endif
                                            @if(filled($contact->reply))
                                                <span class="badge badge-soft-primary">{{ translate('Replied') }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn action-btn action-btn--view" href="{{ route('admin.users.contact.contact-view', [$contact['id']]) }}" title="{{ translate('messages.View') }}"><i class="tio-visible-outlined"></i>
                                            </a>
                                            <a class="btn action-btn action-btn--delete form-alert" href="javascript:" data-id="contact-{{ $contact['id'] }}" data-message="{{ translate('messages.Want to delete this message?') }}" title="{{ translate('messages.Delete') }}"><i class="tio-delete-outlined"></i>
                                            </a>
                                            <form action="{{ route('admin.users.contact.contact-delete', [$contact['id']]) }}"
                                                    method="post" id="contact-{{ $contact['id'] }}">
                                                @csrf @method('delete')
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if(count($contacts) !== 0)
                    <hr>
                    @endif
                    <div class="page-area">
                        {!! $contacts->withQueryString()->links() !!}
                    </div>
                    @if(count($contacts) === 0)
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
    <script src="{{asset('public/assets/admin')}}/js/view-pages/contact-index.js"></script>
@endpush
