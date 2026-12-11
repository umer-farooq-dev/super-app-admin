<form action="{{ route('admin.business-settings.zone.weight.update', $weight->id) }}" method="post"
    class="tps tps-drawer" id="weight-offcanvas-form">
    @csrf
    <div class="custom-offcanvas-header tps-drawer__head">
        <span class="tps-card__brand"><i class="tio-weight-outlined"></i></span>
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ translate('Edit weight') }}</h3>
        </div>
        <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
    </div>

    @include('admin-views.weight.partials._form-body', [
        'weight' => $weight,
        'submitLabel' => translate('messages.Update'),
    ])
</form>
