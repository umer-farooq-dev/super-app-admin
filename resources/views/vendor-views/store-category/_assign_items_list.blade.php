@php($isService = $isService ?? false)
@if (count($items) === 0)
    <div class="aid__empty">
        <img src="{{ asset('public/assets/admin/img/empty.png') }}" alt="" width="72">
        <p>{{ $isService ? translate('No uncategorized services to assign.') : translate('No uncategorized items to assign.') }}</p>
    </div>
@else
    <ul class="aid__items">
        @foreach ($items as $item)
            @php($is_locked = (int) $item->store_category_id === (int) $category->id)
            @php($variations = $isService ? [] : (json_decode($item->getRawOriginal('food_variations') ?? '', true) ?: json_decode($item->getRawOriginal('variations') ?? '', true) ?: []))
            @php($price = $isService ? $item->base_price : $item->price)
            <li class="assign-item-row aid__row {{ $is_locked ? 'is-selected is-locked' : '' }}">
                <label class="aid__label" for="assign_item_{{ $item->id }}">
                    <input class="assign-item-checkbox aid__check"
                        type="checkbox"
                        name="item_ids[]"
                        value="{{ $item->id }}"
                        id="assign_item_{{ $item->id }}"
                        {{ $is_locked ? 'checked disabled' : '' }}>
                    <img class="aid__thumb onerror-image"
                        src="{{ $isService ? $item->thumbnail_full_url : $item->image_full_url }}"
                        data-onerror-image="{{ asset('public/assets/admin/img/100x100/img2.jpg') }}"
                        alt="" loading="lazy">
                    <span class="aid__info">
                        <span class="aid__name" title="{{ $item->name }}">{{ $item->name }}</span>
                        <span class="aid__meta">
                            <span>#{{ $item->id }}</span>
                            @if (!is_null($price))
                                <span>{{ \App\CentralLogics\Helpers::format_currency($price) }}</span>
                            @endif
                            @if (count($variations) > 0)
                                <span>{{ translate('Variations') }}: {{ count($variations) }}</span>
                            @endif
                        </span>
                    </span>
                    @if ($is_locked)
                        <span class="aid__chip" title="{{ translate('Already added to this category') }}">
                            <i class="tio-checkmark-circle"></i> {{ translate('Added') }}
                        </span>
                    @endif
                </label>
            </li>
        @endforeach
    </ul>
@endif
