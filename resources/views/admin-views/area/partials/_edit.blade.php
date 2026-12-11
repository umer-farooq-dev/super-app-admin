<form action="{{ route('admin.business-settings.zone.area.update', $area->id) }}" method="post" class="tps tps-drawer"
    id="area-offcanvas-form">
    @csrf
    <div class="custom-offcanvas-header tps-drawer__head">
        <span class="tps-card__brand"><i class="tio-poi-outlined"></i></span>
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ translate('Edit area') }}</h3>
        </div>
        <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
    </div>

    @include('admin-views.area.partials._form-body', [
        'area' => $area,
        'submitLabel' => translate('messages.Update'),
    ])
</form>
