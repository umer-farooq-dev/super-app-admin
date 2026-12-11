@extends('layouts.admin.app')

@section('title', translate('Additional setup'))
@section('pro_customer_additional_setup', 'active')

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
@php($createMaxPriority = $faqCount + 1)

<div class="content container-fluid tps">
    <div class="page-header">
        <h1 class="page-header-title">
            <i class="tio-star"></i>
            <span>{{ translate('Additional setup') }}</span>
        </h1>
    </div>

    @include('admin-views.pro-customer.partials._additional-tabs')

    <div id="pro-faq-section">
        <form action="{{ route('admin.pro-customer.faq.store') }}" method="post" class="tps-card tps-card--sticky-foot mb-3">
                @csrf
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-help-outlined"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('messages.Add FAQ') }}</h2>
                        <p class="tps-card__subtitle">{{ translate('messages.Questions shown to customers on the pro membership page.') }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    <div>
                        @if ($language)
                            <div class="js-nav-scroller hs-nav-scroller-horizontal">
                                <ul class="nav nav-tabs mb-3 border-0">
                                    <li class="nav-item">
                                        <a class="nav-link lang_link active" href="#" id="default-link-faq-create">{{ translate('Default') }}</a>
                                    </li>
                                    @foreach ($language as $lang)
                                        <li class="nav-item">
                                            <a class="nav-link lang_link" href="#" id="{{ $lang }}-link-faq-create">
                                                {{ \App\CentralLogics\Helpers::get_language_name($lang) . ' (' . strtoupper($lang) . ')' }}
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <input type="hidden" name="lang[]" value="default">
                        <div class="lang_form" id="default-form-faq-create">
                            @include('admin-views.pro-customer.partials._faq-fields', [
                                'localeLabel'      => translate('Default'),
                                'localeKey'        => 'default',
                                'questionRequired' => true,
                                'maxPriority'      => $createMaxPriority,
                                'selectedPriority' => $createMaxPriority,
                                'showPriority'     => true,
                            ])
                        </div>

                        @if ($language)
                            @foreach ($language as $lang)
                                <input type="hidden" name="lang[]" value="{{ $lang }}">
                                <div class="d-none lang_form" id="{{ $lang }}-form-faq-create">
                                    @include('admin-views.pro-customer.partials._faq-fields', [
                                        'localeLabel'      => strtoupper($lang),
                                        'localeKey'        => $lang,
                                        'questionRequired' => false,
                                        'showPriority'     => false,
                                    ])
                                </div>
                            @endforeach
                        @endif
                    </div>
                </div>
                <div class="tps-card__foot">
                    <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                    <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-add-circle"></i> {{ translate('Add') }}</button>
                </div>
        </form>

        <div id="pro-faq-list" class="card p-xxl-20 p-3">
            <div class="search--button-wrapper mb-3">
                @include('partials._table-head', [
                    'title'    => translate('FAQ list'),
                    'count'    => $faqs->total(),
                ])
                <form class="search-form" method="get" action="{{ route('admin.pro-customer.additional-setup') }}">
                    <div class="input-group input--group">
                        <input id="datatableSearch_" type="search" name="search"
                            value="{{ request()->search ?? '' }}" class="form-control"
                            placeholder="{{ translate('Search') }}">
                        <button type="submit" class="btn btn--secondary"><i class="tio-search"></i></button>
                    </div>
                </form>
            </div>

            <div class="table-responsive datatable-custom py-0">
                <table class="table table-borderless table-thead-borderless table-align-middle table-nowrap card-table">
                    <thead class="thead-light border-0">
                        <tr>
                            <th class="border-top-0 text-capitalize">{{ translate('messages.SL') }}</th>
                            <th class="border-top-0 text-capitalize">{{ translate('messages.Question') }}</th>
                            <th class="border-top-0 text-capitalize">{{ translate('messages.Answer') }}</th>
                            <th class="border-top-0 text-capitalize">{{ translate('messages.Priority') }}</th>
                            <th class="border-top-0 text-capitalize">{{ translate('messages.Status') }}</th>
                            <th class="text-center border-top-0 text-capitalize">{{ translate('messages.Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($faqs as $k => $faq)
                            <tr>
                                <td>{{ $k + $faqs->firstItem() }}</td>
                                <td>
                                    <div class="text--title word-break min-w-100px line-limit-2 max-w-220px text-wrap">{{ $faq->question }}</div>
                                </td>
                                <td>
                                    <div class="word-break min-w-170px line-limit-3 max-w-450px text-wrap">{{ $faq->answer }}</div>
                                </td>
                                <td>{{ $faq->priority }}</td>
                                <td>
                                    <label class="toggle-switch toggle-switch-sm mb-0">
                                        <input type="checkbox" class="toggle-switch-input pro-faq-status-toggle"
                                            data-url-on="{{ route('admin.pro-customer.faq.status', [$faq->id, 1]) }}"
                                            data-url-off="{{ route('admin.pro-customer.faq.status', [$faq->id, 0]) }}"
                                            {{ $faq->status ? 'checked' : '' }}>
                                        <span class="toggle-switch-label">
                                            <span class="toggle-switch-indicator"></span>
                                        </span>
                                    </label>
                                </td>
                                <td>
                                    <div class="btn--container justify-content-center">
                                        <a class="btn action-btn action-btn--view"
                                            href="javascript:"
                                            data-toggle="modal"
                                            data-target="#quick_view_faq_{{ $faq->id }}"
                                            title="{{ translate('Quick view') }}">
                                            <i class="tio-visible-outlined"></i>
                                        </a>
                                        <a class="btn action-btn action-btn--edit offcanvas-trigger"
                                            href="javascript:"
                                            data-target="#offcanvas__editfaq-{{ $faq->id }}"
                                            title="{{ translate('Edit') }}">
                                            <i class="tio-edit"></i>
                                        </a>
                                        <a class="btn action-btn action-btn--delete form-alert"
                                            href="javascript:"
                                            data-id="pro-faq-delete-{{ $faq->id }}"
                                            data-message="{{ translate('Want to delete this FAQ?') }}"
                                            title="{{ translate('messages.Delete') }}">
                                            <i class="tio-delete-outlined"></i>
                                        </a>
                                        <form action="{{ route('admin.pro-customer.faq.delete', $faq->id) }}" method="post"
                                            id="pro-faq-delete-{{ $faq->id }}">
                                            @csrf @method('delete')
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($faqs->isEmpty())
                <div class="empty--data text-center py-5 my-4 bg-light2 rounded">
                    <img src="{{ asset('public/assets/admin/img/no-data.png') }}" alt="empty"
                        style="max-width:140px;height:auto;" class="mb-3">
                    <h5 class="fs-16 mb-1 text-capitalize">{{ translate('messages.No FAQs Yet') }}</h5>
                    <p class="fs-12 gray-dark mb-0">{{ translate('messages.Add your first FAQ above to help pro customers understand the program.') }}</p>
                </div>
            @endif
            <div class="page-area mt-3">{!! $faqs->links() !!}</div>
        </div>
    </div>
</div>

@foreach($faqs as $faq)
    @include('admin-views.pro-customer.partials._faq-edit-offcanvas', ['faq' => $faq, 'language' => $language, 'faqCount' => $faqCount])
    @include('admin-views.pro-customer.partials._faq-view-modal', ['faq' => $faq])
@endforeach
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>

@endsection

@push('script_2')
<script>
    "use strict";

    function bindCounter(scope) {
        $(scope).find('.pro-faq-question-input').off('input.proFaq').on('input.proFaq', function () {
            $(this).closest('.form-group').find('.pro-faq-question-counter').text($(this).val().length + '/150');
        }).trigger('input.proFaq');
        $(scope).find('.pro-faq-answer-input').off('input.proFaq').on('input.proFaq', function () {
            $(this).closest('.form-group').find('.pro-faq-answer-counter').text($(this).val().length + '/500');
        }).trigger('input.proFaq');
    }

    $(function () {
        bindCounter('#pro-faq-list');
        $('[id^="offcanvas__editfaq-"]').each(function () {
            bindCounter(this);
        });

        $(document).on('submit', '.search-form', function (e) {
            e.preventDefault();
            var params = $(this).serialize();
            window.location.href = $(this).attr('action') + (params ? '?' + params : '') + '#pro-faq-list';
        });

        $(document).on('click', '.page-area a[href]', function () {
            var href = $(this).attr('href');
            if (href && href !== '#' && href.indexOf('#') === -1) {
                this.href = href + '#pro-faq-list';
            }
        });
    });

    $(document).on('change', '.pro-faq-status-toggle', function () {
        window.location.href = this.checked ? $(this).data('url-on') : $(this).data('url-off');
    });
</script>
@endpush
