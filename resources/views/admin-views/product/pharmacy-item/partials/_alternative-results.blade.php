@forelse ($items as $result)
    <div role="button" tabindex="0" class="list-group-item list-group-item-action d-flex align-items-center gap-2 cursor-pointer alternative-result"
        data-id="{{ $result->id }}">
        <img class="avatar avatar-sm rounded onerror-image" src="{{ $result->image_full_url }}"
            data-onerror-image="{{ asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="">
        <span class="flex-grow-1 text-left min-w-0">
            <span class="d-block text-title line--limit-1">{{ $result->name }}</span>
            <small class="d-block text-muted line--limit-1">{{ $result->short_description }}</small>
        </span>
        <i class="tio-checkmark-circle text-success alternative-result__check d-none"></i>
        <template class="alternative-result__card">
            @include('admin-views.product.pharmacy-item.partials._alternative-card', ['alternative' => $result])
        </template>
    </div>
@empty
    <div class="list-group-item text-center text-muted">{{ translate('messages.No data found') }}</div>
@endforelse
