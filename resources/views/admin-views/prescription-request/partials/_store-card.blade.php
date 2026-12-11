<div class="d-flex align-items-center gap-2">
    <img class="rx-avatar" src="{{ $store?->logo_full_url }}" alt="">
    <div class="min-w-0">
        <div class="text-title font-weight-semibold text-truncate">{{ $store?->name }}</div>
        <div class="fs-12 text-muted text-truncate">{{ $store?->phone }}@if ($store?->email) | {{ $store->email }}@endif</div>
    </div>
</div>
