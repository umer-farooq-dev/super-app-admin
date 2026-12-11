<div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3 mb-3">
    <h3 class="mb-0">{{ translate('Offer Details') }}</h3>
    <button type="button" class="btn-close rx-offcanvas-close border-0 bg-transparent" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
</div>
<div class="px-3 pb-3">
    <div class="rx-panel mb-3">
        <h5 class="mb-2">{{ translate('messages.Store Information') }}</h5>
        @include('admin-views.prescription-request.partials._store-card', ['store' => $store])
    </div>
    <div class="rx-panel mb-3">
        <h5 class="mb-2">{{ translate('messages.Available Item') }} ({{ count($offer['available_items']) }})</h5>
        @forelse ($offer['available_items'] as $line)
            <div class="rx-card mb-2">@include('vendor-views.prescription-request.partials._offer-line', ['line' => $line])</div>
        @empty
            <p class="text-muted mb-0">{{ translate('messages.No available medicine') }}</p>
        @endforelse
        <div class="d-flex justify-content-between font-weight-bold mt-2">
            <span>{{ translate('messages.Subtotal') }}</span>
            <span>{{ \App\CentralLogics\Helpers::format_currency($offer['subtotal']) }}</span>
        </div>
    </div>
    <div class="rx-panel">
        <h5 class="mb-2">{{ translate('messages.Unavailable Item') }} ({{ count($offer['unavailable_items']) }})</h5>
        @forelse ($offer['unavailable_items'] as $line)
            <div class="rx-card mb-2">
                @include('vendor-views.prescription-request.partials._offer-line', ['line' => $line])
                @if ($line['alternatives'])
                    <div class="fs-12 text-muted mt-3 mb-1">{{ translate('messages.Alternative Item') }}</div>
                    @foreach ($line['alternatives'] as $alternative)
                        @include('vendor-views.prescription-request.partials._offer-line', ['line' => $alternative])
                    @endforeach
                @else
                    <div class="fs-12 text-center text-muted mt-2">{{ translate('messages.No Alternative Item') }}</div>
                @endif
            </div>
        @empty
            <p class="text-muted mb-0">{{ translate('messages.No unavailable medicine') }}</p>
        @endforelse
    </div>
</div>
