<div id="offcanvas__editplan-{{ $plan->id }}" class="custom-offcanvas d-flex flex-column" style="--offcanvas-width: 520px">
    <form action="{{ route('admin.pro-customer.plan.update', $plan->id) }}" method="post"
          id="pro-plan-edit-form-{{ $plan->id }}" class="tps tps-drawer">
        @csrf
        @method('put')
        <div class="custom-offcanvas-header tps-drawer__head">
            <span class="tps-card__brand"><i class="tio-edit"></i></span>
            <div class="tps-card__titles">
                <h3 class="tps-card__title">{{ translate('Edit subscription plan') }}</h3>
            </div>
            <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('Close') }}"><i class="tio-clear"></i></button>
        </div>

        @include('admin-views.pro-customer.partials._plan-form-body', [
            'plan' => $plan,
            'suffix' => '-plan-edit-' . $plan->id,
            'submitLabel' => translate('Update'),
            'submitIcon' => 'tio-save',
        ])
    </form>
</div>
