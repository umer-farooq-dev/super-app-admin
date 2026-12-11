@php
    $details = [
        'pasted_script' => translate('A whole script or URL is saved here. Paste only the ID.'),
        'whitespace' => translate('The ID has a space before or after it. Save it again without the space.'),
        'no_response' => translate('No answer from Google'),
        'unknown_container' => translate('Google has no published container with this ID. Publish the container in Tag Manager.'),
        'unknown_stream' => translate('Google does not recognise this measurement ID, or its web stream has no settings yet.'),
    ];
    $google = ['google_analytics', 'google_tag_manager'];
@endphp

<ul class="tps-check-list" id="analytics-test-results">
    @foreach ($analyticsTools as $tool)
        @php($check = $results[$tool['key']] ?? null)
        @if (($check['detail'] ?? null) === 'format')
            @php($check['detail'] = translate('This does not look like a valid ID. Expected format') . ': ' . $tool['placeholder'])
        @endif
        @include('admin-views.business-settings.partials._check-row', [
            'name' => $tool['title'],
            'check' => $check,
            'info' => match ($check['state'] ?? null) {
                'pass' => in_array($tool['key'], $google, true)
                    ? translate('Google knows this ID and it is sent to the website.')
                    : translate('The ID format is right and it is sent to the website. Confirm events arrive in the platform\'s own event tester.'),
                'off' => translate('The ID looks right, but the tool is switched off, so it is not sent to the website.'),
                default => null,
            },
        ])
    @endforeach
</ul>
