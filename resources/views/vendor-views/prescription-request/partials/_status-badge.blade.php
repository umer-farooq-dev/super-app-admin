@switch($status)
    @case('submitted')
        <span class="badge badge-soft-success">{{ translate('messages.Submitted') }}</span>
        @break
    @case('approved')
        <span class="badge badge-soft-primary">{{ translate('messages.Approved') }}</span>
        @break
    @case('assigned')
        <span class="badge badge-soft-warning">{{ translate('messages.Assigned') }}</span>
        @break
    @case('not_accepted')
        <span class="badge badge-soft-danger">{{ translate('messages.Not Accepted') }}</span>
        @break
    @case('cancelled')
        <span class="badge badge-soft-secondary">{{ translate('messages.Cancelled') }}</span>
        @break
    @default
        <span class="badge badge-soft-info">{{ translate('messages.Pending') }}</span>
@endswitch
