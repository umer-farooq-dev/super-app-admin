@extends('layouts.admin.app')

@section('title', translate('Disbursement settings'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    @php use App\CentralLogics\Helpers; @endphp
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

        @php($disbursement_type = Helpers::get_business_settings('disbursement_type') ?? 'manual')
        @php($store_disbursement_time_period = Helpers::get_business_settings('store_disbursement_time_period') ?? 1)
        @php($store_disbursement_week_start = Helpers::get_business_settings('store_disbursement_week_start') ?? 'saturday')
        @php($store_disbursement_create_time = Helpers::get_business_settings('store_disbursement_create_time') ?? '')
        @php($store_disbursement_min_amount = Helpers::get_business_settings('store_disbursement_min_amount') ?? '')
        @php($store_disbursement_waiting_time = Helpers::get_business_settings('store_disbursement_waiting_time') ?? '')
        @php($dm_disbursement_time_period = Helpers::get_business_settings('dm_disbursement_time_period') ?? '')
        @php($dm_disbursement_week_start = Helpers::get_business_settings('dm_disbursement_week_start') ?? 'saturday')
        @php($dm_disbursement_create_time = Helpers::get_business_settings('dm_disbursement_create_time') ?? '')
        @php($dm_disbursement_min_amount = Helpers::get_business_settings('dm_disbursement_min_amount') ?? '')
        @php($dm_disbursement_waiting_time = Helpers::get_business_settings('dm_disbursement_waiting_time') ?? '')
        @php($week_days = collect(['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'])->mapWithKeys(fn ($day) => [$day => \Carbon\Carbon::parse($day)->translatedFormat('l')]))

        <form action="{{ route('admin.business-settings.update-disbursement') }}" method="post" enctype="multipart/form-data">
            @csrf
            <div class="row g-3">
                <div class="col-12" id="disbursement_setup_section">
                    <div class="tps-card" id="disbursement_request_type_section">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-settings-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Disbursement request type') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('Select manual to approve payouts individually, or automated to process them automatically') }}</p>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="form-group m-0">
                                <div class="restaurant-type-group border flex-nowrap">
                                    <label class="form-check form--check w-100">
                                        <input class="form-check-input" type="radio" value="manual"
                                            name="disbursement_type" id="disbursement_type"
                                            {{ $disbursement_type == 'manual' ? 'checked' : '' }}>
                                        <span class="form-check-label">
                                            {{ translate('Manual request') }}
                                        </span>
                                    </label>
                                    <label class="form-check form--check w-100">
                                        <input class="form-check-input" type="radio" value="automated"
                                            name="disbursement_type" id="disbursement_type2"
                                            {{ $disbursement_type == 'automated' ? 'checked' : '' }}>
                                        <span class="form-check-label">
                                            {{ translate('Automated request') }}
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 automated_disbursement_section {{ $disbursement_type == 'manual' ? 'd-none' : '' }}"
                    id="scheduler_dependency_section">
                    <div class="tps-card">
                        <div class="tps-card__head align-items-center border-0">
                            <span class="tps-card__brand"><i class="tio-time"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Scheduler dependency') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('Automated disbursement runs through Laravel\'s scheduler. Configure one cron entry on your server and every scheduled task — including disbursement — runs from it.') }}</p>
                            </div>
                            <div class="tps-card__aside">
                                <button type="button" class="btn btn--primary" data-toggle="modal"
                                    data-target="#disbursementSchedulerModal">
                                    <i class="tio-search"></i> {{ translate('Check dependencies') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 automated_disbursement_section {{ $disbursement_type == 'manual' ? 'd-none' : '' }}"
                    id="disbursement_request_setup_section">
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="tps-card">
                                <div class="tps-card__head">
                                    <span class="tps-card__brand"><i class="tio-shop-outlined"></i></span>
                                    <div class="tps-card__titles">
                                        <h2 class="tps-card__title">{{ translate('Vendor panel disbursement request') }}</h2>
                                        <p class="tps-card__subtitle">{{ translate('Configure the parameters for when vendors can request disbursements.') }}</p>
                                    </div>
                                </div>
                                <div class="tps-card__body">
                                    <div class="row g-3">
                                        <div class="col-sm-6" id="store_time_period_section">
                                            <div class="tps-field form-group mb-0">
                                                <label for="store_disbursement_time_period" class="tps-field__label">
                                                    {{ translate('Create disbursements') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Choose how the disbursement request will be generated: monthly, weekly or daily.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <select name="store_disbursement_time_period" id="store_disbursement_time_period" class="form-control" required>
                                                    <option value="daily" {{ $store_disbursement_time_period == 'daily' ? 'selected' : '' }}>{{ translate('Daily') }}</option>
                                                    <option value="weekly" {{ $store_disbursement_time_period == 'weekly' ? 'selected' : '' }}>{{ translate('Weekly') }}</option>
                                                    <option value="monthly" {{ $store_disbursement_time_period == 'monthly' ? 'selected' : '' }}>{{ translate('messages.monthly') }}</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-sm-6 {{ $store_disbursement_time_period == 'weekly' ? '' : 'd-none' }}" id="store_week_day_section">
                                            <div class="tps-field form-group mb-0">
                                                <label for="store_disbursement_week_start" class="tps-field__label">
                                                    {{ translate('Week start') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Choose when the week starts for the new disbursement request. This section will only appear when weekly disbursement is selected.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <select name="store_disbursement_week_start" id="store_disbursement_week_start" class="form-control" required>
                                                    @foreach ($week_days as $day => $day_label)
                                                        <option value="{{ $day }}" {{ $store_disbursement_week_start == $day ? 'selected' : '' }}>{{ $day_label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="tps-field form-group mb-0">
                                                <label for="store_disbursement_create_time" class="tps-field__label">
                                                    {{ translate('Create time') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Define when the new disbursement request will be generated automatically.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <input type="time" id="store_disbursement_create_time" class="form-control h--45px"
                                                    name="store_disbursement_create_time"
                                                    value="{{ $store_disbursement_create_time }}" required>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="tps-field form-group mb-0">
                                                <label for="store_disbursement_min_amount" class="tps-field__label">
                                                    {{ translate('Minimum amount') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Enter the minimum amount to be eligible for generating an auto-disbursement request.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <input id="store_disbursement_min_amount" type="number"
                                                    placeholder="{{ translate('Ex') . ': 100' }}"
                                                    class="form-control h--45px" min="1"
                                                    name="store_disbursement_min_amount"
                                                    value="{{ $store_disbursement_min_amount }}" required>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="tps-field form-group mb-0">
                                                <label for="store_disbursement_waiting_time" class="tps-field__label">
                                                    {{ translate('Days needed to complete disbursement') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Enter the number of days in which the disbursement will be completed.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <input id="store_disbursement_waiting_time" type="number"
                                                    placeholder="{{ translate('Ex') . ': 7' }}" min="1"
                                                    class="form-control h--45px"
                                                    name="store_disbursement_waiting_time"
                                                    value="{{ $store_disbursement_waiting_time }}" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="tps-card">
                                <div class="tps-card__head">
                                    <span class="tps-card__brand"><i class="tio-bike"></i></span>
                                    <div class="tps-card__titles">
                                        <h2 class="tps-card__title">{{ translate('Deliveryman disbursement request') }}</h2>
                                        <p class="tps-card__subtitle">{{ translate('Set parameters for when delivery drivers can request disbursements.') }}</p>
                                    </div>
                                </div>
                                <div class="tps-card__body">
                                    <div class="row g-3">
                                        <div class="col-sm-6" id="dm_time_period_section">
                                            <div class="tps-field form-group mb-0">
                                                <label for="dm_disbursement_time_period" class="tps-field__label">
                                                    {{ translate('Create disbursements') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Choose how the disbursement request will be generated: monthly, weekly or daily.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <select name="dm_disbursement_time_period" id="dm_disbursement_time_period" class="form-control" required>
                                                    <option value="daily" {{ $dm_disbursement_time_period == 'daily' ? 'selected' : '' }}>{{ translate('Daily') }}</option>
                                                    <option value="weekly" {{ $dm_disbursement_time_period == 'weekly' ? 'selected' : '' }}>{{ translate('Weekly') }}</option>
                                                    <option value="monthly" {{ $dm_disbursement_time_period == 'monthly' ? 'selected' : '' }}>{{ translate('messages.monthly') }}</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-sm-6 {{ $dm_disbursement_time_period == 'weekly' ? '' : 'd-none' }}" id="dm_week_day_section">
                                            <div class="tps-field form-group mb-0">
                                                <label for="dm_disbursement_week_start" class="tps-field__label">
                                                    {{ translate('Week start') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Choose when the week starts for the new disbursement request. This section will only appear when weekly disbursement is selected.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <select name="dm_disbursement_week_start" id="dm_disbursement_week_start" class="form-control" required>
                                                    @foreach ($week_days as $day => $day_label)
                                                        <option value="{{ $day }}" {{ $dm_disbursement_week_start == $day ? 'selected' : '' }}>{{ $day_label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="tps-field form-group mb-0">
                                                <label for="dm_disbursement_create_time" class="tps-field__label">
                                                    {{ translate('Create time') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Define when the new disbursement request will be generated automatically.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <input id="dm_disbursement_create_time" type="time" class="form-control h--45px"
                                                    name="dm_disbursement_create_time"
                                                    value="{{ $dm_disbursement_create_time }}" required>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="tps-field form-group mb-0">
                                                <label for="dm_disbursement_min_amount" class="tps-field__label">
                                                    {{ translate('Minimum amount') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Enter the minimum amount to be eligible for generating an auto-disbursement request.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <input id="dm_disbursement_min_amount" type="number"
                                                    placeholder="{{ translate('Ex') . ': 100' }}"
                                                    class="form-control h--45px" min="1"
                                                    name="dm_disbursement_min_amount"
                                                    value="{{ $dm_disbursement_min_amount }}" required>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="tps-field form-group mb-0">
                                                <label for="dm_disbursement_waiting_time" class="tps-field__label">
                                                    {{ translate('Days needed to complete disbursement') }}
                                                    <span class="tps-req">*</span>
                                                    <span class="input-label-secondary text--title" data-toggle="tooltip" data-placement="right"
                                                        data-original-title="{{ translate('Enter the number of days in which the disbursement will be completed.') }}">
                                                        <i class="tio-info text-muted"></i>
                                                    </span>
                                                </label>
                                                <input id="dm_disbursement_waiting_time" type="number"
                                                    min="1" placeholder="{{ translate('Ex') . ': 7' }}"
                                                    class="form-control h--45px"
                                                    name="dm_disbursement_waiting_time"
                                                    value="{{ $dm_disbursement_waiting_time }}" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 tps-actions--sticky">
                    <div class="tps-card">
                        <div class="tps-card__foot">
                            <button type="reset" class="btn btn--reset location-reload min-w-120px"><i class="tio-refresh"></i> {{ translate('messages.Reset') }}</button>
                            <button type="submit" class="btn btn--primary call-demo min-w-120px"><i class="tio-save"></i> {{ translate('Save information') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>

        <?php
            $disbursementCronLine = '* * * * * cd ' . base_path() . ' && php artisan schedule:run >> /dev/null 2>&1';
            $disbursementSchedulerSupervisor = "[program:6ammart-scheduler]\n"
                . "process_name=%(program_name)s\n"
                . "command=php " . base_path('artisan') . " schedule:work\n"
                . "autostart=true\n"
                . "autorestart=true\n"
                . "user=www-data\n"
                . "numprocs=1\n"
                . "redirect_stderr=true\n"
                . "stdout_logfile=" . storage_path('logs/scheduler.log') . "\n"
                . "stopwaitsecs=60";
        ?>

        <div class="modal" id="disbursementSchedulerModal" tabindex="-1" role="dialog" aria-labelledby="disbursementSchedulerModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header modal-header--pro">
                        <span class="modal-header__icon" aria-hidden="true"><i class="tio-info-outined"></i></span>
                        <h5 class="modal-title" id="disbursementSchedulerModalLabel">{{ translate('Disbursement scheduler dependency') }}</h5>
                        <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="Close"><span class="tio-clear" aria-hidden="true"></span></button>
                    </div>
                    <div class="modal-body">
                        <p class="fs-13 mb-3">
                            {{ translate('When Automated Request is selected, Laravel\'s scheduler runs the disbursement commands based on the time period (daily / weekly / monthly) and create-time configured above. Pick ONE launcher for the scheduler.') }} {{ translate('Commands') }}: <code>dm:disbursement</code>, <code>store:disbursement</code>
                        </p>

                        <div class="bg-light rounded p-3 mb-3">
                            <h6 class="mb-2">{{ translate('Option') }} 1 — {{ translate('Cron drives the scheduler') }}</h6>
                            <p class="fs-12 mb-2">
                                {{ translate('Add this line to your crontab. Laravel decides which scheduled commands fire.') }}
                            </p>
                            <div class="input--group input-group">
                                <input type="text" value="{{ $disbursementCronLine }}" class="form-control" id="disbursementCronCommand" readonly>
                                <button type="button" class="btn btn-primary disbursementCronCopy"><i class="tio-copy"></i> {{ translate('Copy') }}</button>
                            </div>
                        </div>

                        <div class="bg-light rounded p-3 mb-0">
                            <h6 class="mb-2">{{ translate('Option') }} 2 — {{ translate('Supervisor drives the scheduler (no cron)') }}</h6>
                            <p class="fs-12 mb-2">
                                {{ translate('Use this if you can\'t install a cron entry (Docker, some shared hosts). Supervisor keeps the scheduler worker alive, and the worker runs the scheduler every minute.') }} {{ translate('Commands') }}: <code>schedule:work</code>, <code>schedule:run</code>
                            </p>
                            <textarea class="form-control mb-2" id="disbursementSchedulerSupervisorBlock" rows="10" readonly>{{ $disbursementSchedulerSupervisor }}</textarea>
                            <button type="button" class="btn btn-primary disbursementSchedulerSupervisorCopy"><i class="tio-copy"></i> {{ translate('Copy') }}</button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="tio-clear"></i> {{ translate('Close') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div id="global_guideline_offcanvas"
        class="custom-offcanvas d-flex flex-column justify-content-between global_guideline_offcanvas">
        <div>
            <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3">
                <h3 class="mb-0">{{ translate('Disbursement guideline') }}</h3>
                <button type="button"
                    class="btn-close w-25px h-25px border rounded-circle d-center bg--secondary offcanvas-close fz-15px p-0"
                    aria-label="Close">&times;</button>
            </div>

            <div class="custom-offcanvas-body offcanvas-height-100 py-3 px-md-4 px-3">
                <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
                    <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                        <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                            type="button" data-toggle="collapse" data-target="#disbursement_setup"
                            aria-expanded="true">
                            <div
                                class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                                <i class="tio-down-ui"></i>
                            </div>
                            <span
                                class="font-semibold text-left fs-14 text-title">{{ translate('Disbursement setup') }}</span>
                        </button>
                        <a href="#disbursement_setup_section"
                            class="text-info text-underline fs-12 text-nowrap offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
                    </div>
                    <div class="collapse mt-3 show" id="disbursement_setup">
                        <div class="card card-body">
                            <div class="">
                                <h5 class="mb-3">{{ translate('Disbursement setup') }}</h5>
                                <p class="fs-12 mb-0">
                                    {{ translate('messages.Manages payouts to vendors and delivery personnel from completed orders, commissions and deductions.') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>


                <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
                    <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                        <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                            type="button" data-toggle="collapse" data-target="#disbursement_request_type"
                            aria-expanded="true">
                            <div
                                class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                                <i class="tio-down-ui"></i>
                            </div>
                            <span
                                class="font-semibold text-left fs-14 text-title">{{ translate('Disbursement request type') }}</span>
                        </button>
                        <a href="#disbursement_request_type_section"
                            class="text-info text-underline fs-12 text-nowrap offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
                    </div>
                    <div class="collapse mt-3" id="disbursement_request_type">
                        <div class="card card-body">
                            <div class="">
                                <h5 class="mb-3">{{ translate('Disbursement request type') }}</h5>
                                <p class="fs-12 mb-3">
                                    {{ translate('messages.Disbursement requests can be manual or automated. This setting decides which.') }}
                                </p>
                                <ul class="mb-0 fs-12">
                                    <li class="font-semibold">
                                        {{ translate('Manual disbursement') }}
                                    </li>
                                    <p class="mb-3">
                                        {{ translate('messages.Admin reviews and approves each payout request before processing.') }}
                                    </p>
                                    <li class="font-semibold">
                                        {{ translate('Automated disbursement') }}
                                    </li>
                                    <p class="mb-3">
                                        {{ translate('messages.The system automatically processes payouts according to predefined schedules (daily, weekly, or monthly).') }}
                                    </p>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="py-3 px-3 bg-light rounded mb-3 mb-sm-20">
                    <div class="d-flex gap-2 align-items-center justify-content-between overflow-hidden">
                        <button class="btn-collapse d-flex gap-2 align-items-center bg-transparent border-0 p-0 collapsed"
                            type="button" data-toggle="collapse" data-target="#disbursement_request_setup"
                            aria-expanded="true">
                            <div
                                class="btn-collapse-icon w-35px h-35px bg-white d-flex align-items-center justify-content-center border icon-btn rounded-circle fs-12 lh-1">
                                <i class="tio-down-ui"></i>
                            </div>
                            <span
                                class="font-semibold text-left fs-14 text-title">{{ translate('Disbursement request setup') }}</span>
                        </button>
                        <a href="#disbursement_request_setup_section"
                            class="text-info text-underline fs-12 text-nowrap offcanvas-close-btn">{{ translate('Let\'s setup') }}</a>
                    </div>
                    <div class="collapse mt-3" id="disbursement_request_setup">
                        <div class="card card-body">
                            <div class="">
                                <h5 class="mb-3">{{ translate('Disbursement request setup') }}</h5>
                                <p class="fs-12 mb-0">
                                    {{ translate('messages.Configure how and when earnings are paid out to vendors and delivery personnel.') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>

@endsection
@push('script_2')
    <script src="{{ asset('public/assets/admin/js/view-pages/disbursement.js') }}"></script>
    <script>
        "use strict";
        $(function() {
            @if ($disbursement_type == 'manual')
                $('.automated_disbursement_section').hide();
            @endif

            $('.offcanvas-close-btn').on('click', function(e) {
                e.preventDefault();
                $('.global_guideline_offcanvas').removeClass('open');
                $('#offcanvasOverlay').removeClass('show');
                $('html, body').animate({
                    scrollTop: $($(this).attr('href')).offset().top - 100
                }, 500);
            });

            function copyFromElement(id) {
                var el = document.getElementById(id);
                el.select();
                el.setSelectionRange(0, 99999);
                try {
                    document.execCommand("copy");
                    toastr.success('{{ translate('Copied to clipboard') }}');
                } catch (err) {
                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(el.value).then(function () {
                            toastr.success('{{ translate('Copied to clipboard') }}');
                        });
                    }
                }
            }
            $(document).on('click', '.disbursementCronCopy', function (e) {
                e.preventDefault();
                copyFromElement('disbursementCronCommand');
            });
            $(document).on('click', '.disbursementSchedulerSupervisorCopy', function (e) {
                e.preventDefault();
                copyFromElement('disbursementSchedulerSupervisorBlock');
            });
        });
    </script>
@endpush
