@foreach($notifications as $userNotification)
    @php($inputKey = $user_type . '_' . $userNotification['key'])
    @include('admin-views.business-settings.partials._fcm-message-row', [
        'row' => [
            'field' => $inputKey . '_message',
            'status' => $inputKey . '_status',
            'label' => translate($userNotification['value']),
            'required' => true,
        ],
        'message' => $notificationMessages[$inputKey] ?? null,
    ])
@endforeach
