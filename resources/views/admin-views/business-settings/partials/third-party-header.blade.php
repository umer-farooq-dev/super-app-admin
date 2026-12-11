<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h1 class="page-header-title">
        <span class="page-header-icon">
            <i class="{{ $icon ?? 'tio-settings' }}"></i>
        </span>
        <span>{{ $title }}</span>
    </h1>

    @if (! empty($helpTarget))
        <div class="page-header-actions">
            <button type="button" class="btn btn--primary-light" data-toggle="modal" data-target="{{ $helpTarget }}">
                <i class="tio-info-outined"></i> {{ $helpLabel ?? translate('How it works') }}
            </button>
        </div>
    @endif
</div>

@include('admin-views.business-settings.partials.third-party-links')
