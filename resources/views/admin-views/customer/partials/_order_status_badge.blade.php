{{-- Order status badge: the same labels and colours as the main admin order list (order/list.blade.php). @param string $status --}}
@php
    $order_status_labels = [
        'pending' => translate('Pending'),
        'confirmed' => translate('messages.confirmed'),
        'accepted' => translate('Accepted'),
        'processing' => translate('Processing'),
        'handover' => translate('messages.handover'),
        'picked_up' => translate('Out for delivery'),
        'delivered' => translate('Delivered'),
        'canceled' => translate('Canceled'),
        'failed' => translate('Payment failed'),
        'refund_requested' => translate('messages.Refund requested'),
        'refunded' => translate('Refunded'),
        'refund_request_canceled' => translate('messages.Refund request canceled'),
    ];
    $order_status_badges = [
        'pending' => 'badge-soft-primary',
        'confirmed' => 'badge-soft-info',
        'accepted' => 'badge-soft-info',
        'processing' => 'badge-soft-warning',
        'handover' => 'badge-soft-warning',
        'picked_up' => 'badge-soft-warning',
        'delivered' => 'badge-soft-success',
        'canceled' => 'badge-soft-danger',
        'failed' => 'badge-soft-danger',
        'refund_requested' => 'badge-soft-warning',
        'refunded' => 'badge-soft-info',
        'refund_request_canceled' => 'badge-soft-secondary',
    ];
@endphp
<span class="badge {{ $order_status_badges[$status] ?? 'badge-soft-secondary' }}">{{ $order_status_labels[$status] ?? str_replace('_', ' ', $status) }}</span>
