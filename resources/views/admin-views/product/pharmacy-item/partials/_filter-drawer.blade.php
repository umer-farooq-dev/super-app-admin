<div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
    <div class="card card-lg sidebar-card sidebar-footer-fixed">
        @include('partials._filter-drawer-head', ['fd_title' => translate('Item Filter')])

        <form class="card-body sidebar-body sidebar-scrollbar" method="get" action="{{ route('admin.item.list') }}">
            @foreach (array_filter(\Illuminate\Support\Arr::only($filters, ['search', 'sort', 'direction', 'store_id']), fn ($value) => $value !== null && $value !== '') as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach

            <small class="text-cap mb-3">{{ translate('messages.Category') }}</small>
            <select name="category_id" class="form-control js-select2-custom">
                <option value="">{{ translate('messages.All Categories') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" {{ ($filters['category_id'] ?? '') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                @endforeach
            </select>

            <hr class="my-4">

            <small class="text-cap mb-3">{{ translate('messages.Status') }}</small>
            <select name="status" class="form-control js-select2-custom">
                <option value="">{{ translate('messages.All') }}</option>
                <option value="1" {{ ($filters['status'] ?? '') === '1' ? 'selected' : '' }}>{{ translate('messages.Active') }}</option>
                <option value="0" {{ ($filters['status'] ?? '') === '0' ? 'selected' : '' }}>{{ translate('messages.Inactive') }}</option>
            </select>

            <div class="card-footer sidebar-footer">
                <div class="row gx-2">
                    <div class="col">
                        <a class="btn btn-block btn-white" href="{{ request()->fullUrlWithoutQuery(['category_id', 'status', 'page']) }}">
                            <i class="tio-clear-circle-outlined"></i> {{ translate('messages.Clear all') }}
                        </a>
                    </div>
                    <div class="col">
                        <button type="submit" class="btn btn-block btn-primary"><i class="tio-filter-list"></i> {{ translate('messages.Apply filters') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
