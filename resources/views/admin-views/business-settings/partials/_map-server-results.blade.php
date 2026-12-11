@php
    $checks = [
        'geocode' => 'Geocoding API',
        'place_autocomplete' => 'Places API (New)',
        'distance_matrix' => 'Routes API: computeRouteMatrix',
        'directions' => 'Routes API: computeRoutes',
    ];
@endphp

<ul class="tps-check-list" id="map-server-results">
    @foreach ($checks as $key => $name)
        @php($tested = isset($results) && array_key_exists($key, $results))
        @php($error = $tested ? $results[$key] : null)
        <li class="tps-check">
            <div>
                <span class="tps-check__name">{{ $name }}</span>
                @if ($error)
                    <span class="tps-check__detail tps-check__detail--fail">{{ $error === 'no_response' ? translate('No answer from Google') : $error }}</span>
                @endif
            </div>
            @if (! $tested)
                <span class="tps-pill tps-pill--off">{{ translate('Not tested') }}</span>
            @elseif ($error)
                <span class="tps-pill tps-pill--fail">{{ translate('Failed') }}</span>
            @else
                <span class="tps-pill tps-pill--on">{{ translate('Working') }}</span>
            @endif
        </li>
    @endforeach
</ul>
