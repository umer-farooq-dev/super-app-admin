@php
    $order_status_badges = [
        'pending' => ['label' => translate('Pending'), 'tone' => 'info'],
        'confirmed' => ['label' => translate('messages.confirmed'), 'tone' => 'info'],
        'accepted' => ['label' => translate('Accepted'), 'tone' => 'info'],
        'processing' => ['label' => translate('Processing'), 'tone' => 'warning'],
        'handover' => ['label' => translate('messages.handover'), 'tone' => 'warning'],
        'picked_up' => ['label' => translate('Out for delivery'), 'tone' => 'warning'],
        'delivered' => ['label' => translate('Delivered'), 'tone' => 'success'],
        'failed' => ['label' => translate('Payment failed'), 'tone' => 'danger'],
        'canceled' => ['label' => translate('Canceled'), 'tone' => 'danger'],
        'refund_requested' => ['label' => translate('Refund requested'), 'tone' => 'warning'],
        'refund_request_canceled' => ['label' => translate('Refund request canceled'), 'tone' => 'danger'],
        'refunded' => ['label' => translate('Refunded'), 'tone' => 'danger'],
    ];
    $badge = $order_status_badges[$status] ?? ['label' => ucfirst(str_replace('_', ' ', $status)), 'tone' => 'secondary'];
@endphp
<span class="badge badge-soft-{{ $badge['tone'] }}">{{ $badge['label'] }}</span>
