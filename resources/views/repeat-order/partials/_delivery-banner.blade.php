<div class="alert alert-soft-primary d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <span><i class="tio-repeat"></i> {{ translate('This order is part of repeat order') }} #{{ $order->repeatRootId() }}@if ($order->isRepeatOverdue()) <span class="badge badge-soft-danger ml-1">{{ translate('Overdue') }}</span>@endif</span>
    <a href="{{ route($repeatRoute, ['id' => $order->repeatRootId()]) }}" class="btn btn-sm btn-outline-primary">{{ translate('Back to repeat order') }}</a>
</div>
