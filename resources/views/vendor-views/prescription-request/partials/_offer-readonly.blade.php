<div class="rx-panel mb-3">
    <h5 class="mb-3">{{ translate('messages.Available Medicine') }}</h5>
    @forelse ($offer['available_items'] as $line)
        <div class="rx-card mb-2">@include('vendor-views.prescription-request.partials._offer-line', ['line' => $line])</div>
    @empty
        <p class="text-muted mb-0">{{ translate('messages.No available medicine') }}</p>
    @endforelse
</div>
<div class="rx-panel">
    <h5 class="mb-3">{{ translate('messages.Unavailable Medicine') }}</h5>
    @forelse ($offer['unavailable_items'] as $line)
        <div class="rx-card mb-2">
            <div class="fs-12 text-muted mb-1">{{ translate('messages.Unavailable Medicine') }}</div>
            @include('vendor-views.prescription-request.partials._offer-line', ['line' => $line])
            @if ($line['alternatives'])
                <div class="fs-12 text-muted mt-3 mb-1">{{ translate('messages.Alternative Medicine') }}</div>
                @foreach ($line['alternatives'] as $alternative)
                    @include('vendor-views.prescription-request.partials._offer-line', ['line' => $alternative])
                @endforeach
            @endif
        </div>
    @empty
        <p class="text-muted mb-0">{{ translate('messages.No unavailable medicine') }}</p>
    @endforelse
</div>
