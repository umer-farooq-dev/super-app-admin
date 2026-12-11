@php
    $details = [
        'no_response' => translate('No answer from OpenAI'),
        'model_not_found' => translate('This key has no access to the model the AI features use. Check the project\'s model access in OpenAI.'),
        'insufficient_quota' => translate('The OpenAI account has no credit left. Add credit or raise the usage limit in OpenAI billing.'),
        'rate_limit_exceeded' => translate('OpenAI is rate-limiting this key right now. Wait a minute and run the test again.'),
    ];
@endphp

<ul class="tps-check-list" id="openai-test-results">
    @include('admin-views.business-settings.partials._check-row', [
        'name' => translate('API key and organization'),
        'check' => $results['key'] ?? null,
        'info' => null,
    ])
    @include('admin-views.business-settings.partials._check-row', [
        'name' => translate('Model access') . ': ' . $model,
        'check' => $results['model'] ?? null,
        'info' => null,
    ])
    @include('admin-views.business-settings.partials._check-row', [
        'name' => translate('Credit'),
        'check' => $results['credit'] ?? null,
        'info' => ($results['credit']['state'] ?? null) === 'pass' ? translate('A one-word reply was generated.') : null,
    ])
</ul>
