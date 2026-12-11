<form action="{{ route('admin.business-settings.zone.dimension.update', $dimension->id) }}" method="post"
    class="tps tps-drawer" id="dimension-offcanvas-form" data-ajax-form
    data-ajax-refresh="[data-ajax-region]" data-ajax-close="#offcanvas__dimension">
    @csrf
    <div class="custom-offcanvas-header tps-drawer__head">
        <span class="tps-card__brand"><i class="tio-cube"></i></span>
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ translate('Edit dimension') }}</h3>
        </div>
        <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
    </div>

    @include('admin-views.dimension.partials._form-body', [
        'dimension' => $dimension,
        'submitLabel' => translate('messages.Update'),
    ])
</form>
