<form action="{{ route('admin.medicine-form.update', [$medicineForm->id]) }}" method="post"
    class="tps tps-drawer" id="medicine-form-edit-form"
    data-ajax-form
    data-ajax-refresh="[data-ajax-region]"
    data-ajax-close="#offcanvas__medicine_form">
    @csrf
    <div class="custom-offcanvas-header tps-drawer__head">
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ translate('Edit Medicine Form') }}</h3>
        </div>
        <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
    </div>

    <div class="tps-drawer__body">
        <div class="tps-drawer__section tps-drawer__panel">
            @include('admin-views.medicine-form.partials._form-fields', [
                'suffix' => '_edit',
            ])
        </div>
    </div>

    <div class="custom-offcanvas-footer tps-drawer__foot">
        <button type="reset" class="btn btn--reset">{{ translate('messages.Reset') }}</button>
        <button type="submit" class="btn btn--primary">{{ translate('messages.Update') }}</button>
    </div>
</form>
