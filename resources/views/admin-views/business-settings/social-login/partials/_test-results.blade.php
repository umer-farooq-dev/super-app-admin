@php
    $providers = [
        'google' => ['name' => 'Google', 'checks' => ['credentials' => translate('Client ID and secret')]],
        'facebook' => ['name' => 'Facebook', 'checks' => ['credentials' => translate('App ID and secret')]],
        'apple' => ['name' => 'Apple', 'checks' => [
            'key' => translate('Key file, team ID and key ID'),
            'web' => translate('Client ID for the website'),
            'app' => translate('Client ID for the app'),
        ]],
    ];

    $details = [
        'no_response' => translate('No answer from the provider'),
        'key_missing' => translate('The key file is not on this server. Upload it again.'),
        'key_on_cloud' => translate('The key file is on cloud storage, but Apple sign-in reads it from this server, so sign-in fails.'),
        'key_invalid' => translate('The uploaded key file is not a valid private key.'),
    ];

    $pills = [
        'pass' => ['tps-pill--on', translate('Working')],
        'fail' => ['tps-pill--fail', translate('Failed')],
        'not_set' => ['tps-pill--warn', translate('Not set')],
        'skipped' => ['tps-pill--off', translate('Not tested')],
    ];
@endphp

<div class="d-flex flex-column gap-4" id="social-test-results">
    @foreach ($providers as $medium => $provider)
        <div>
            <div class="d-flex align-items-center gap-2 mb-2">
                <img src="{{ asset('/public/assets/admin/img') }}/{{ $medium }}.svg" alt="" width="20" height="20">
                <h3 class="tps-group__label m-0">{{ $provider['name'] }}</h3>
            </div>
            <ul class="tps-check-list">
                @foreach ($provider['checks'] as $key => $name)
                    @php($check = $results[$medium][$key] ?? null)
                    @php($pill = $pills[$check['state'] ?? 'skipped'])
                    <li class="tps-check">
                        <div>
                            <span class="tps-check__name">{{ $name }}</span>
                            @if (! empty($check['detail']))
                                <span class="tps-check__detail {{ $check['state'] === 'fail' ? 'tps-check__detail--fail' : '' }}">{{ $details[$check['detail']] ?? $check['detail'] }}</span>
                            @endif
                        </div>
                        <span class="tps-pill {{ $pill[0] }}">{{ $pill[1] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
