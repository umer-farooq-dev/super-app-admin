@php($isService = $isService ?? false)
<form id="assignItemsForm"
      action="{{ route('vendor.store-category.items.assign', $category->id) }}"
      method="post"
      class="tps tps-drawer aid"
      data-search-url="{{ route('vendor.store-category.items.search', $category->id) }}">
    @csrf

    <div class="custom-offcanvas-header tps-drawer__head">
        <span class="tps-card__brand"><i class="tio-category-outlined"></i></span>
        <div class="tps-card__titles min-w-0">
            <h3 class="tps-card__title">{{ $isService ? translate('Select services for category') : translate('Select items for category') }}</h3>
            <p class="tps-card__subtitle text-truncate" title="{{ $category->name }}">{{ $category->name }}</p>
        </div>
        <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
    </div>

    <div class="tps-drawer__body aid__body">
        <div class="aid__notes">
            <div class="tps-note tps-note--info">
                <i class="tio-info-outined"></i>
                <p>
                    @if ($isService)
                        {{ translate('Once you create store categories, you must add your services to those categories. Without assigning services, they will not appear on your store details page. If you want to proceed with the main category, you can skip adding any store categories.') }}
                    @else
                        {{ translate('Items must be assigned to a store category to appear on your store page. Skip to use the main category.') }}
                    @endif
                </p>
            </div>

            @if ($unassignedCount > 0)
                <div class="tps-note tps-note--warn">
                    <i class="tio-warning-outlined"></i>
                    <p>
                        <strong>{{ $isService ? translate('Unassigned services') : translate('Unassigned items') }}: {{ $unassignedCount }}</strong>
                    </p>
                </div>
            @endif
        </div>

        <div class="aid__toolbar">
            <label class="aid__search mb-0">
                <i class="tio-search"></i>
                <input type="search" name="assign_search" class="form-control"
                    placeholder="{{ translate('Search by name or ID') }}"
                    aria-label="{{ translate('Search by name or ID') }}"
                    autocomplete="off">
            </label>
            <div class="aid__bar">
                <label class="aid__select-all mb-0">
                    <input type="checkbox" id="assignItemsSelectAll" class="aid__check">
                    <span>{{ translate('Select all') }}</span>
                </label>
                <span class="aid__count">
                    {{ translate('Selected') }}: <strong id="assignItemsSelectedCount">0</strong>
                </span>
            </div>
        </div>

        <div id="assignItemsListContainer" class="aid__list"
            aria-label="{{ $isService ? translate('Service list') : translate('Item list') }}">
            @include('vendor-views.store-category._assign_items_list', [
                'items' => $items,
                'category' => $category,
                'isService' => $isService,
            ])
        </div>
    </div>

    <div class="tps-drawer__foot">
        <button type="button" class="btn btn--reset reset-assign-btn"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
        <button type="submit" class="btn btn--primary"><i class="tio-save"></i> {{ translate('Save') }}</button>
    </div>
</form>
