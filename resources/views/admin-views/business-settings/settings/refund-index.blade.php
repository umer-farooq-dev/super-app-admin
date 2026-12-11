@extends('layouts.admin.app')

@section('title', translate('Refund settings'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('Business setup') }}</span>
            </h1>
            @include('admin-views.business-settings.partials.nav-menu')
        </div>

        <div class="row g-3">
            <div class="col-12">
                @php($config = $refund_active_status ?? null)
                <div class="tps-card" id="refund_mode_section">
                    <div class="tps-card__head align-items-center">
                        <span class="tps-card__brand"><i class="tio-undo"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Refund request mode') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Lets customers request refunds on their orders. Turn off to remove the option.') }}</p>
                        </div>
                        <div class="tps-card__aside">
                            <div class="tps-field form-group mb-0">
                                <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control">
                                    <span class="pr-1 d-flex align-items-center switch--label">
                                        <span class="line--limit-1">{{ translate('messages.Status') }}</span>
                                    </span>
                                    <input type="checkbox" class="status toggle-switch-input refund-mode"
                                        {{ isset($config) && $config ? 'checked' : '' }}>
                                    <span class="toggle-switch-label text mb-0">
                                        <span class="toggle-switch-indicator"></span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card" id="refund_reason_section">
                    <div class="tps-card__head">
                        <span class="tps-card__brand"><i class="tio-add-circle-outlined"></i></span>
                        <div class="tps-card__titles">
                            <h2 class="tps-card__title">{{ translate('Add refund reason') }}</h2>
                            <p class="tps-card__subtitle">{{ translate('Customers pick one of these reasons when they request a refund.') }}</p>
                        </div>
                    </div>
                    <div class="tps-card__body">
                        <form action="{{ route('admin.refund.refund_reason') }}" method="post">
                            @csrf
                            @if($language)
                            <ul class="nav nav-tabs nav--tabs mt-0 mb-20">
                                <li class="nav-item">
                                    <a class="nav-link lang_link active"
                                    href="#"
                                    id="default-link">{{ translate('Default') }}</a>
                                </li>
                                @foreach ($language as $lang)
                                    <li class="nav-item">
                                        <a class="nav-link lang_link"
                                            href="#"
                                            id="{{ $lang }}-link">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                                    </li>
                                @endforeach
                            </ul>
                            @endif
                            <div class="row align-items-end">
                                <div class="col-md-12 tps-field form-group mb-0 lang_form default-form">
                                    <label for="reason" class="tps-field__label">{{ translate('Refund reason') }} ({{ translate('Default') }})
                                        <span class="form-label-secondary" data-toggle="tooltip" data-placement="right" data-original-title="{{ translate('Write the related refund reasons that customers must select to request a refund.') }}">
                                            <i class="tio-info text-muted"></i>
                                        </span>
                                        <span class="tps-req">*</span>
                                    </label>
                                    <textarea id="reason" type="text" class="form-control" rows="1" maxlength="150" name="reason[]"
                                        placeholder="{{ translate('Ex') . ': ' . translate('Item is broken') }}"></textarea>
                                    <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/150</span>
                                    <input type="hidden" name="lang[]" value="default">
                                </div>
                                @if ($language)
                                @foreach ($language as $lang)
                                    <div class="col-md-12 tps-field form-group mb-0 d-none lang_form" id="{{ $lang }}-form">
                                        <label for="reason{{ $lang }}" class="tps-field__label">{{ translate('Refund reason') }} ({{ strtoupper($lang) }})</label>
                                        <textarea id="reason{{ $lang }}" type="text" class="form-control" rows="1" maxlength="150" name="reason[]"
                                            placeholder="{{ translate('Ex') . ': ' . translate('Item is broken') }}"></textarea>
                                        <span class="text-right text-counting color-A7A7A7 d-block mt-1">0/150</span>
                                        <input type="hidden" name="lang[]" value="{{ $lang }}">
                                    </div>
                                @endforeach
                                @endif
                            </div>
                            <div class="btn--container justify-content-end mt-20">
                                <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                                <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('messages.Save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="tps-card">
                    <div class="card-header py-2 border-0">
                        <div class="search--button-wrapper">
                            @include('partials._table-head', [
                                'title'    => translate('Refund reason list'),
                                'count'    => $reasons->total(),
                                'count_id' => 'itemCount',
                            ])
                            <form class="search-form">
                                <div class="input-group input--group">
                                    <input id="datatableSearch" name="search" value="{{ request()?->search ?? null }}"
                                        type="search" class="form-control h--40px"
                                        placeholder="{{ translate('Search by keyword') }}"
                                        aria-label="{{ translate('Search') }}">
                                    <button type="submit" class="btn btn--secondary h--40px"><i
                                            class="tio-search"></i></button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <div class="table-responsive datatable-custom">
                        <table class="table table-borderless table-thead-bordered table-align-middle">
                            <thead class="thead-light">
                                <tr>
                                    <th class="border-0">{{ translate('messages.Reason') }}</th>
                                    <th class="border-0">{{ translate('messages.Status') }}</th>
                                    <th class="border-0 text-center">{{ translate('messages.Action') }}</th>
                                </tr>
                            </thead>
                            <tbody id="table-div">
                            @foreach($reasons as $reason)
                                <tr>
                                    <td>
                                        <span class="d-block fs-14 min-w-176px line--limit-2 text-body text-dark" title="{{ $reason->reason }}">
                                            {{ Str::limit($reason->reason, 50, '...') }}
                                        </span>
                                    </td>
                                    <td>
                                        <label class="toggle-switch toggle-switch-sm" for="stocksCheckbox{{ $reason->id }}">
                                            <input type="checkbox" data-url="{{ route('admin.refund.reason_status', [$reason['id'], $reason->status ? 0 : 1]) }}" class="toggle-switch-input redirect-url" id="stocksCheckbox{{ $reason->id }}" {{ $reason->status ? 'checked' : '' }}>
                                            <span class="toggle-switch-label">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                        </label>
                                    </td>
                                    <td>
                                        <div class="btn--container justify-content-center">
                                            <a class="btn btn-sm text-end action-btn action-btn--edit offcanvas-trigger data-info-show"
                                                data-target="#offcanvas__customBtn3"
                                                data-id="{{ $reason->id }}"
                                                data-url="{{ route('admin.refund.reason-edit', [$reason->id]) }}"
                                                href="javascript:"
                                                title="{{ translate('Edit refund reason') }}"><i
                                                    class="tio-edit"></i></a>
                                            <a class="btn btn-sm action-btn action-btn--delete form-alert" href="javascript:"
                                                data-id="refund_reason-{{ $reason['id'] }}"
                                                data-message="{{ translate('Want to delete this refund reason?') }}"
                                                title="{{ translate('messages.Delete') }}">
                                                <i class="tio-delete-outlined"></i>
                                            </a>
                                            <form action="{{ route('admin.refund.reason_delete', [$reason['id']]) }}"
                                                method="post" id="refund_reason-{{ $reason['id'] }}">
                                                @csrf @method('delete')
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($reasons) !== 0)
                        <hr>
                    @endif
                    <div class="page-area">
                        {!! $reasons->withQueryString()->links() !!}
                    </div>
                    @if (count($reasons) === 0)
                        <div class="empty--data">
                            <img src="{{ asset('/public/assets/admin/img/svg/no_record.svg') }}" alt="public">
                            <p class="fs-12">{{ translate('No data found') }}</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

<div id="global_guideline_offcanvas"
    class="custom-offcanvas d-flex flex-column justify-content-between global_guideline_offcanvas">
    <div>
        <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
            <h3 class="mb-0">{{ translate('Refund settings guideline') }}</h3>
            <button type="button"
                class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary offcanvas-close fz-15px p-0"
                aria-label="Close">&times;</button>
        </div>

        <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
            <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                    type="button" data-toggle="collapse" data-target="#refund_mode_guide" aria-expanded="true">
                    <div
                        class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                        <i class="tio-down-ui"></i>
                    </div>
                    <span class="font-semibold text-left fs-14 text-title">{{ translate('Refund request mode') }}</span>
                </button>
                <a href="#refund_mode_section"
                    class="text-info text-underline fs-12 text-nowrap offcanvas-close offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
            </div>
            <div class="collapse mt-3 show" id="refund_mode_guide">
                <div class="card card-body">
                    <div class="">
                        <h5 class="mb-3">{{ translate('Refund request mode') }}</h5>
                        <p class="fs-12 mb-0">
                            {{ translate('Lets customers request refunds on their orders. Turn off to remove the option.') }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
            <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                    type="button" data-toggle="collapse" data-target="#refund_reason_guide" aria-expanded="true">
                    <div
                        class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                        <i class="tio-down-ui"></i>
                    </div>
                    <span class="font-semibold text-left fs-14 text-title">{{ translate('Refund reason') }}</span>
                </button>
                <a href="#refund_reason_section"
                    class="text-info text-underline fs-12 text-nowrap offcanvas-close offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
            </div>
            <div class="collapse mt-3" id="refund_reason_guide">
                <div class="card card-body">
                    <div class="">
                        <h5 class="mb-3">{{ translate('Refund reason') }}</h5>
                        <p class="fs-12 mb-0">
                            {{ translate('Create and manage the refund reasons customers choose from, and control which are active.') }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>
    <div id="offcanvas__customBtn3" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div id="data-view" class="h-100">
        </div>
    </div>

@endsection
@push('script_2')
    <script src="{{asset('public/assets/admin/js/view-pages/offcanvas-edit.js')}}"></script>
<script>

    $('.refund-mode').on('click', function(event){
        event.preventDefault();
        Swal.fire({
            title: '{{ translate('Are you sure?') }}' ,
            text: '{{ ($refund_active_status ?? null) ? translate('Want to turn off refund requests?') : translate('Want to turn on refund requests?') }}',
            type: 'warning',
            showCancelButton: true,
            cancelButtonColor: 'default',
            confirmButtonColor: '#377dff',
            cancelButtonText: '{{translate('messages.No')}}',
            confirmButtonText: '{{translate('messages.Yes')}}',
            reverseButtons: true
        }).then((result) => {
            if (result.value) {
                $.get({
                    url: '{{ route('admin.refund.refund_mode') }}',
                    contentType: false,
                    processData: false,
                    beforeSend: function() {
                        $('#loading').show();
                    },
                    success: function(data) {
                        toastr.success(data.message);
                    },
                    complete: function() {
                        location.reload();
                        $('#loading').hide();
                    },
                });
            }
        })

    });


    </script>

@endpush
