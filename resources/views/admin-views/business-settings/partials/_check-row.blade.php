@php($pills = [
    'pass' => ['tps-pill--on', translate('Working')],
    'fail' => ['tps-pill--fail', translate('Failed')],
    'not_set' => ['tps-pill--warn', translate('Not set')],
    'skipped' => ['tps-pill--off', translate('Not tested')],
    'manual' => ['tps-pill--warn', translate('Test payment needed')],
    'off' => ['tps-pill--warn', translate('Switched off')],
])
@php($state = $check['state'] ?? 'skipped')
<li class="tps-check">
    <div>
        <span class="tps-check__name">{{ $name }}</span>
        @if (! empty($check['detail']))
            <span class="tps-check__detail tps-check__detail--fail">{{ $details[$check['detail']] ?? $check['detail'] }}</span>
        @elseif (! empty($info))
            <span class="tps-check__detail">{{ $info }}</span>
        @endif
    </div>
    <span class="tps-pill {{ $pills[$state][0] }}">{{ $pills[$state][1] }}</span>
</li>
