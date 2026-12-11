{{--
    A customer document's files (1–4 images or pdfs) as thumbnails; each opens in a new tab and has a
    download link. A file missing from storage shows a "File not available" placeholder instead.
    @param \Modules\Rental\Entities\RentalCustomerDocument $document
    @param int $height   thumbnail height in px (default 110)
--}}
@php($thumbHeight = $height ?? 110)
@php($boxStyle = 'width: '.round($thumbHeight * 1.55).'px; height: '.$thumbHeight.'px;')
<div class="d-flex flex-wrap gap-2">
    @foreach ($document->files() as $file)
        @if ($document->fileAvailable($file['name']))
            <div class="d-flex flex-column align-items-center gap-1">
                <a href="{{ $file['url'] }}" target="_blank" rel="noopener"
                   class="d-flex align-items-center justify-content-center bg-white border rounded overflow-hidden"
                   style="{{ $boxStyle }}" title="{{ translate('Open') }}">
                    @if ($file['type'] === 'pdf')
                        <span class="d-flex flex-column align-items-center text-muted fs-12">
                            <i class="tio-document-text-outlined fs-24"></i>PDF
                        </span>
                    @else
                        <img src="{{ $file['url'] }}" alt="{{ translate('Document') }}" class="w-100 h-100" style="object-fit: contain;">
                    @endif
                </a>
                <a href="{{ $file['url'] }}" download="{{ $file['name'] }}" class="fs-12 text--primary">
                    <i class="tio-download-to"></i> {{ translate('messages.Download') }}
                </a>
            </div>
        @else
            <div class="d-flex flex-column align-items-center justify-content-center bg-light border rounded text-muted fs-12 text-center px-2"
                 style="{{ $boxStyle }}">
                <i class="tio-file-outlined fs-24"></i>{{ translate('messages.File not available') }}
            </div>
        @endif
    @endforeach
</div>
