        <div class="page-header">
            @if ($deliveryMan?->application_status == 'approved')
                <h1 class="page-header-title text-break">
                    <span class="page-header-icon">
                        <img src="{{ asset('public/assets/admin/img/outline/delivery-man.svg') }}" alt="">
                    </span>
                    <span>{{ translate('Deliveryman preview') }}</span>
                </h1>
                @include('admin-views.delivery-man.partials._tab_menu')
            @else
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h1 class="page-header-title text-break">
                        <span class="page-header-icon">
                            <img src="{{ asset('public/assets/admin/img/outline/delivery-man.svg') }}" alt="">
                        </span>
                        <span>{{ translate('Deliveryman preview') }}</span>
                    </h1>

                    <div class="btn--container">
                        <a class="btn btn-primary text-capitalize font-weight-medium fs-12" data-toggle="tooltip"
                            data-placement="top" data-original-title="{{ translate('Edit') }}"
                            href="{{ route('admin.users.delivery-man.edit', [$deliveryMan['id']]) }}">
                            <i class="tio-edit"></i>
                            {{ translate('messages.Edit information') }}
                        </a>

                        @if ($deliveryMan?->application_status != 'denied')
                            <a class="btn btn-danger text-capitalize font-weight-medium request-alert fs-12"
                                data-url="{{ route('admin.users.delivery-man.application', [$deliveryMan['id'], 'denied']) }}"
                                data-message="{{ translate('messages.You want to deny this application') }}"
                                href="javascript:">
                                <i class="tio-clear-circle-outlined"></i> {{ translate('messages.Reject') }}
                            </a>
                        @endif

                        <a class="btn btn-success text-capitalize font-weight-medium request-alert fs-12"
                            data-url="{{ route('admin.users.delivery-man.application', [$deliveryMan['id'], 'approved']) }}"
                            data-message="{{ translate('messages.You want to approve this application') }}"
                            href="javascript:">
                            <i class="tio-checkmark-circle-outlined"></i> {{ translate('Approve') }}
                        </a>
                    </div>
                </div>
            @endif
        </div>
