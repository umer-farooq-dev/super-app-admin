@php
    $details = [
        'no_response' => translate('No answer from Google'),
        'no_domains' => translate('No authorised domains are set in Firebase Authentication.'),
        'phone_disabled' => translate('Phone sign-in is not enabled in Firebase Authentication.'),
    ];
@endphp

<ul class="tps-check-list" id="firebase-test-results">
    @include('admin-views.business-settings.partials._check-row', [
        'name' => translate('Web API key'),
        'check' => $results['key'] ?? null,
        'info' => isset($results['key']['info']) ? translate('Project') . ': ' . $results['key']['info'] : null,
    ])
    @include('admin-views.business-settings.partials._check-row', [
        'name' => translate('OTP verification'),
        'check' => $results['verify'] ?? null,
        'info' => null,
    ])
    @include('admin-views.business-settings.partials._check-row', [
        'name' => translate('Authorised domains'),
        'check' => $results['domains'] ?? null,
        'info' => $results['domains']['info'] ?? null,
    ])
</ul>
