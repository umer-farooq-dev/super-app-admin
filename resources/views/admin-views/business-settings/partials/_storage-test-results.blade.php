@php
    $details = [
        'content_mismatch' => translate('The file read back did not match what was written.'),
        'still_exists' => translate('The file was still there after it was deleted.'),
        'not_public' => translate('Files are not publicly readable, so images will not show to customers. Allow public read on the bucket.'),
    ];

    $sections = [
        'local' => [translate('Local storage'), [
            'write' => translate('Write a file'),
            'read' => translate('Read it back'),
            'delete' => translate('Delete it'),
        ]],
        's3' => ['S3', [
            'write' => translate('Write a file'),
            'read' => translate('Read it back'),
            'public' => translate('Open it from its public URL'),
            'delete' => translate('Delete it'),
        ]],
    ];
@endphp

<div class="d-flex flex-column gap-4" id="storage-test-results">
    @foreach ($sections as $disk => [$title, $checks])
        <div>
            <div class="d-flex align-items-center gap-2 mb-2">
                <h3 class="tps-group__label m-0">{{ $title }}</h3>
                @if (($results['active'] ?? null) === $disk)
                    <span class="tps-pill tps-pill--on">{{ translate('In use') }}</span>
                @endif
            </div>
            <ul class="tps-check-list">
                @foreach ($checks as $key => $name)
                    @include('admin-views.business-settings.partials._check-row', [
                        'name' => $name,
                        'check' => $results[$disk][$key] ?? null,
                        'info' => null,
                    ])
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
