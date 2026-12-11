@php
    $checks = [
        'site_key' => translate('Site key'),
        'secret_key' => translate('Secret key'),
        'pair' => translate('Key pair and this domain'),
    ];

    $details = [
        'no_token' => translate('The site key did not return a token. Check that it is a reCAPTCHA v3 key.'),
        'no_response' => translate('No answer from Google'),
        'invalid-input-secret' => translate('Google does not recognise this secret key.'),
        'browser-error' => translate('This domain is not allowed for the site key. Add it in the reCAPTCHA admin console.'),
        'invalid-keys' => translate('The site key and secret key are not a pair, or are for different reCAPTCHA versions.'),
        'invalid-input-response' => translate('Google rejected the token. The site key and secret key may belong to different sites.'),
        'timeout-or-duplicate' => translate('The token expired before it was checked. Run the test again.'),
    ];

    $pills = [
        'pass' => ['tps-pill--on', translate('Working')],
        'fail' => ['tps-pill--fail', translate('Failed')],
        'skipped' => ['tps-pill--off', translate('Not tested')],
    ];
@endphp

<ul class="tps-check-list" id="recaptcha-test-results">
    @foreach ($checks as $key => $name)
        @php($check = $results[$key] ?? ['state' => 'skipped', 'detail' => null])
        <li class="tps-check">
            <div>
                <span class="tps-check__name">{{ $name }}</span>
                @if (! empty($check['detail']))
                    <span class="tps-check__detail tps-check__detail--fail">{{ $details[$check['detail']] ?? $check['detail'] }}</span>
                @elseif ($key === 'pair' && $check['state'] === 'pass')
                    <span class="tps-check__detail">
                        {{ translate('Hostname') }}: {{ $answer['hostname'] ?? '—' }}
                        @if (isset($answer['score']))
                            · {{ translate('Score') }}: {{ $answer['score'] }}
                        @endif
                    </span>
                @endif
            </div>
            <span class="tps-pill {{ $pills[$check['state']][0] }}">{{ $pills[$check['state']][1] }}</span>
        </li>
    @endforeach
</ul>
