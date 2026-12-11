<div id="offcanvas__createplan" class="custom-offcanvas d-flex flex-column" style="--offcanvas-width: 520px">
    <form action="{{ route('admin.pro-customer.plan.store') }}" method="post" id="pro-plan-create-form" class="tps tps-drawer">
        @csrf
        <div class="custom-offcanvas-header tps-drawer__head">
            <span class="tps-card__brand"><i class="tio-star-outlined"></i></span>
            <div class="tps-card__titles">
                <h3 class="tps-card__title">{{ translate('Create subscription plan') }}</h3>
            </div>
            <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('Close') }}"><i class="tio-clear"></i></button>
        </div>

        @include('admin-views.pro-customer.partials._plan-form-body', [
            'plan' => null,
            'suffix' => '-plan-create',
            'submitLabel' => translate('Add'),
            'submitIcon' => 'tio-add-circle',
        ])
    </form>
</div>
