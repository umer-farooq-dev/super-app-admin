<div class="col-md-6 col-xl-4 alternative-card" data-id="{{ $alternative->id }}">
    <div class="d-flex align-items-center gap-3 border rounded p-3 h-100 bg-white">
        <span class="alternative-card__index text-title font-weight-semibold"></span>
        <img class="avatar avatar-xl rounded border onerror-image flex-shrink-0" src="{{ $alternative->image_full_url }}"
            data-onerror-image="{{ asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="">
        <div class="flex-grow-1 min-w-0">
            <div class="text-title line--limit-2">{{ $alternative->name }}</div>
            <small class="d-block text-muted line--limit-1">{{ $alternative->short_description }}</small>
            <span class="d-block text-title font-weight-bold font-size-sm">{{ \App\CentralLogics\Helpers::format_currency($alternative->price) }}</span>
        </div>
        <button type="button" class="btn p-0 border-0 bg-transparent text-danger align-self-start alternative-card__remove"
            title="{{ translate('messages.Remove') }}">
            <i class="tio-clear-circle fs-20"></i>
        </button>
        <input type="hidden" name="alternative_ids[]" value="{{ $alternative->id }}">
    </div>
</div>
