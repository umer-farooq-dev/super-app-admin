<div id="datatableFilterSidebar" class="filter-drawer sidebar sidebar-bordered sidebar-box-shadow">
    <div class="card card-lg sidebar-card sidebar-footer-fixed">
        @include('partials._filter-drawer-head', ['fd_title' => translate('messages.Prescription Request Filter')])

        <form class="card-body sidebar-body sidebar-scrollbar" method="get" action="{{ route('admin.prescription-request.list') }}">
            @if (($filters['search'] ?? '') !== '')
                <input type="hidden" name="search" value="{{ $filters['search'] }}">
            @endif

            @if ($zones)
                <small class="text-cap mb-3">{{ translate('messages.Zone') }}</small>
                <select name="zone_id" class="form-control js-select2-custom">
                    <option value="">{{ translate('messages.All Zones') }}</option>
                    @foreach ($zones as $zone)
                        <option value="{{ $zone['id'] }}" {{ (string) ($filters['zone_id'] ?? '') === (string) $zone['id'] ? 'selected' : '' }}>{{ $zone['name'] }}</option>
                    @endforeach
                </select>

                <hr class="my-4">
            @endif

            <small class="text-cap mb-3">{{ translate('messages.Status') }}</small>
            <div class="fd-grid">
                @foreach (['' => 'All', 'pending' => 'Pending', 'assigned' => 'Assigned', 'approved' => 'Approved', 'cancelled' => 'Cancelled'] as $value => $label)
                    <div class="custom-control custom-radio mb-2">
                        <input type="radio" id="rx-status-{{ $value ?: 'all' }}" name="status" class="custom-control-input" value="{{ $value }}" {{ ($filters['status'] ?? '') === $value ? 'checked' : '' }}>
                        <label class="custom-control-label" for="rx-status-{{ $value ?: 'all' }}">{{ translate('messages.'.$label) }}</label>
                    </div>
                @endforeach
            </div>

            <hr class="my-4">

            <small class="text-cap mb-3">{{ translate('messages.Order type') }}</small>
            <div class="fd-grid">
                @foreach (['' => 'All', 'delivery' => 'Home delivery', 'take_away' => 'Take away'] as $value => $label)
                    <div class="custom-control custom-radio mb-2">
                        <input type="radio" id="rx-order-type-{{ $value ?: 'all' }}" name="order_type" class="custom-control-input" value="{{ $value }}" {{ ($filters['order_type'] ?? '') === $value ? 'checked' : '' }}>
                        <label class="custom-control-label" for="rx-order-type-{{ $value ?: 'all' }}">{{ translate('messages.'.$label) }}</label>
                    </div>
                @endforeach
            </div>

            <hr class="my-4">

            <small class="text-cap mb-3">{{ translate('messages.Date between') }}</small>
            <div class="fd-daterange">
                <div class="fd-daterange__field">
                    <label class="fd-sublabel" for="rx-date-from">{{ translate('messages.from') }}</label>
                    <input type="date" name="from" class="form-control" id="rx-date-from" value="{{ $filters['from'] ?? '' }}">
                </div>
                <div class="fd-daterange__field">
                    <label class="fd-sublabel" for="rx-date-to">{{ translate('messages.to') }}</label>
                    <input type="date" name="to" class="form-control" id="rx-date-to" value="{{ $filters['to'] ?? '' }}">
                </div>
            </div>

            <div class="card-footer sidebar-footer">
                <div class="row gx-2">
                    <div class="col">
                        <a class="btn btn-block btn-white" href="{{ route('admin.prescription-request.list', array_filter(['search' => $filters['search'] ?? null])) }}">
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
