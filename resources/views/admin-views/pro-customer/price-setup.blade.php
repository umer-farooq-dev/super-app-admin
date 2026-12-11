@extends('layouts.admin.app')

@section('title', translate('Price setup'))
@section('pro_customer_price_setup', 'active')

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
<div class="content container-fluid tps">
    <div class="page-header">
        <div class="d-flex flex-wrap justify-content-between align-items-start">
            <div>
                <h1 class="page-header-title">
                    <i class="tio-star"></i>
                    <span>{{ translate('Price setup') }}</span>
                </h1>
            </div>
        </div>
    </div>

    @if($plans->isNotEmpty())
        <div class="tps-card mb-20">
            <div class="tps-card__head align-items-center">
                <span class="tps-card__brand"><i class="tio-money"></i></span>
                <div class="tps-card__titles">
                    <h2 class="tps-card__title">{{ translate('Subscription price') }}</h2>
                    <p class="tps-card__subtitle">{{ translate('Manage subscription packages here') }}</p>
                </div>
                <div class="tps-card__aside">
                    <button type="button" class="btn btn--primary text-nowrap offcanvas-trigger" data-target="#offcanvas__createplan">
                        <i class="tio-add-circle"></i> {{ translate('Add plan') }}
                    </button>
                </div>
            </div>
            <div class="tps-card__body">
                <div class="row g-3">
                    @foreach($plans as $plan)
                        @php($is_trial = $plan->plan_type === 'free_trial')
                        <div class="col-md-6 col-xl-4">
                            <div class="tps-card subscription-plan__card h-100 d-flex flex-column">
                                <div class="tps-card__head align-items-center">
                                    <span class="tps-card__brand">
                                        <img src="{{ asset($is_trial ? 'public/assets/admin/img/for-free.png' : 'public/assets/admin/img/subscription-win-badge.png') }}"
                                             alt="{{ $is_trial ? translate('Free trial') : translate('Paid') }}">
                                    </span>
                                    <div class="tps-card__titles">
                                        <h3 class="tps-card__title text-break">{{ $plan->plan_name }}</h3>
                                        <div class="d-flex align-items-center flex-wrap gap-2 mt-1">
                                            <span class="tps-card__subtitle m-0">{{ $is_trial ? translate('Free trial') : translate('Paid') }}</span>
                                            <span class="tps-pill {{ $plan->status ? 'tps-pill--on' : 'tps-pill--off' }}">
                                                {{ $plan->status ? translate('Active') : translate('Inactive') }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="tps-card__aside">
                                        <label class="toggle-switch toggle-switch-sm m-0" title="{{ $plan->status ? translate('Active') : translate('Inactive') }}">
                                            <input type="checkbox" class="toggle-switch-input pro-plan-status-toggle"
                                                data-url-on="{{ route('admin.pro-customer.plan.status', [$plan->id, 1]) }}"
                                                data-url-off="{{ route('admin.pro-customer.plan.status', [$plan->id, 0]) }}"
                                                {{ $plan->status ? 'checked' : '' }}>
                                            <span class="toggle-switch-label text">
                                                <span class="toggle-switch-indicator"></span>
                                            </span>
                                        </label>
                                    </div>
                                </div>
                                <div class="tps-card__body flex-grow-1">
                                    <p class="mb-0 d-flex align-items-baseline flex-wrap gap-1">
                                        <span class="fs-32 font-semibold text-title lh-1">
                                            {{ $is_trial ? translate('Free') : \App\CentralLogics\Helpers::format_currency($plan->price) }}
                                        </span>
                                        <span class="fs-14 gray-dark">/ {{ $plan->duration }} {{ translate('days') }}</span>
                                    </p>
                                </div>
                                <div class="tps-card__foot">
                                    <a href="javascript:" class="btn action-btn action-btn--delete form-alert mr-auto"
                                        data-id="pro-plan-delete-{{ $plan->id }}"
                                        data-message="{{ translate('Want to delete this plan?') }}"
                                        title="{{ translate('Delete') }}">
                                        <i class="tio-delete-outlined"></i>
                                    </a>
                                    <button type="button" class="btn btn--primary-light pro-plan-edit-trigger"
                                        data-target="#offcanvas__editplan-{{ $plan->id }}">
                                        <i class="tio-edit"></i> {{ translate('Edit') }}
                                    </button>
                                </div>
                                <form action="{{ route('admin.pro-customer.plan.delete', $plan->id) }}" method="post"
                                    id="pro-plan-delete-{{ $plan->id }}" class="d-none">
                                    @csrf @method('delete')
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
                @if($plans->hasPages())
                    <div class="d-flex justify-content-end mt-3">
                        {!! $plans->links() !!}
                    </div>
                @endif
            </div>
        </div>
    @else
        <div class="tps-card">
            <div class="tps-card__body py-5">
                <div class="text-center py-5">
                    <span class="tps-card__brand mx-auto mb-3">
                        <img src="{{ asset('public/assets/admin/img/subscription-win-badge.png') }}" alt="{{ translate('Paid') }}">
                    </span>
                    <h3 class="tps-card__title mb-1">{{ translate('Add subscription plan') }}</h3>
                    <p class="tps-card__subtitle mb-20">{{ translate('No subscription plans added yet') }}</p>
                    <button type="button" class="btn btn--primary text-nowrap offcanvas-trigger" data-target="#offcanvas__createplan">
                        <i class="tio-add-circle"></i> {{ translate('Add plan') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>

@include('admin-views.pro-customer.partials._plan-create-offcanvas')
@foreach($plans as $plan)
    @include('admin-views.pro-customer.partials._plan-edit-offcanvas', ['plan' => $plan, 'language' => $language])
@endforeach

<div id="offcanvasOverlay" class="offcanvas-overlay"></div>
@endsection

@push('script_2')
<script>
    "use strict";

    function bindPlanTypeToggle(scope) {
        $(scope).find('.pro-plan-type').off('change.proPlan').on('change.proPlan', function () {
            var $form = $(this).closest('form');
            var $price = $form.find('input[name="price"]');
            if ($(this).val() === 'free_trial') {
                $price.prop('readonly', true).prop('required', false).val(0);
            } else {
                $price.prop('readonly', false).prop('required', true);
            }
        });
        $(scope).find('.pro-plan-type:checked').trigger('change.proPlan');
    }

    $(function () {
        bindPlanTypeToggle('#offcanvas__createplan');
        $('[id^="offcanvas__editplan-"]').each(function () {
            bindPlanTypeToggle(this);
        });
    });

    $(document).on('click', '.pro-plan-reset', function () {
        var $offcanvas = $(this).closest('.custom-offcanvas');
        $offcanvas.find('form')[0].reset();
        bindPlanTypeToggle($offcanvas[0]);
        $offcanvas.find('input[name="plan_name[]"]').trigger('input.proPlanName');
    });

    $(document).on('change', '.pro-plan-status-toggle', function () {
        window.location.href = this.checked ? $(this).data('url-on') : $(this).data('url-off');
    });

    $(document).on('click', '.pro-plan-edit-trigger', function () {
        var target = $(this).data('target');
        $(target).addClass('open');
        $('#offcanvasOverlay').addClass('show');
    });

    function bindPlanNameCounter(scope) {
        $(scope).find('input[name="plan_name[]"]').off('input.proPlanName').on('input.proPlanName', function () {
            var max = parseInt($(this).attr('maxlength'), 10) || 70;
            var len = $(this).val().length;
            $(this).closest('.lang_form, .form-group').find('.pro-plan-name-counter').text(len + ' / ' + max);
        }).trigger('input.proPlanName');
    }

    $(function () {
        bindPlanNameCounter('#offcanvas__createplan');
        $('[id^="offcanvas__editplan-"]').each(function () {
            bindPlanNameCounter(this);
        });
    });

    $(document).on('submit', '#pro-plan-create-form, form[id^="pro-plan-edit-form-"]', function (e) {
        var $form = $(this);
        var $default = $form.find('.plan-name-default');
        if ($default.length && $default.val().trim() === '') {
            e.preventDefault();
            var $scope = $form.closest('.custom-offcanvas');
            $scope.find('.lang_link').removeClass('active').first().addClass('active');
            $scope.find('.lang_form').addClass('d-none').first().removeClass('d-none');
            if (window.toastr) {
                toastr.error("{{ translate('messages.Default plan name is required') }}");
            }
            $default.trigger('focus');
        }
    });
</script>
@endpush
