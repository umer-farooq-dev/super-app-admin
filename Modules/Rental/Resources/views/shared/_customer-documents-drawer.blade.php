{{--
    "Necessary Identity Document" side drawer (Figma vendor 28792:14529): the driving licence and
    the identity document a self-driven trip needs, with their numbers, expiry dates and files.
    Opened by the "View Required Documents" link (class offcanvas-trigger, data-target this id).
    Include inside @push('script_2').
    @param \Illuminate\Support\Collection $documents  RentalCustomerDocument models
    @param bool $confirmNote  show the "confirming approves" note (pending trips)
--}}
<div id="customerDocumentsDrawer" class="custom-offcanvas d-flex flex-column justify-content-between">
    <div class="d-flex flex-column flex-grow-1">
        <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-4 py-3">
            <h3 class="mb-0 fs-18 text-title">{{ translate('Necessary identity document') }}</h3>
            <button type="button" class="btn-close w-25px h-25px border rounded-circle d-center bg-white text-dark offcanvas-close fz-15px p-0" aria-label="Close">&times;</button>
        </div>
        <div class="custom-offcanvas-body p-4 d-flex flex-column gap-3">
            @foreach ($documents as $document)
                @php($isLicence = $document->type === 'driving_license')
                <div class="bg--secondary rounded p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h4 class="mb-0 text-title">{{ $isLicence ? \Modules\Rental\Support\RentalCustomerDocuments::label($document->type) : translate('Identity document') }}</h4>
                        @if ($document->isExpired())
                            <span class="badge badge-soft-danger">{{ translate('Expired') }}</span>
                        @elseif ($document->status === 'approved')
                            <span class="badge badge-soft-success">{{ translate('Approved') }}</span>
                        @endif
                    </div>
                    <div class="row g-1 fs-13 mb-3">
                        @unless ($isLicence)
                            <div class="col-sm-6"><span class="text-muted text-nowrap">{{ translate('Identity type') }}</span> : <span class="text-title">{{ \Modules\Rental\Support\RentalCustomerDocuments::label($document->type) }}</span></div>
                        @endunless
                        <div class="col-sm-6"><span class="text-muted text-nowrap">{{ \Modules\Rental\Support\RentalCustomerDocuments::numberLabel($document->type) }}</span> : <span class="text-title">{{ $document->number }}</span></div>
                        <div class="col-sm-6"><span class="text-muted text-nowrap">{{ translate('Expiry date') }}</span> : <span class="text-title {{ $document->isExpired() ? 'text-danger' : '' }}">{{ $document->expiry_date->format('d M Y') }}</span></div>
                    </div>
                    <div class="bg-white rounded p-3">
                        @include('rental::shared._customer-document-files', ['document' => $document, 'height' => 120])
                    </div>
                </div>
            @endforeach
            @if (! empty($confirmNote))
                <p class="fs-12 text-muted mb-0">{{ translate('Confirming the trip approves these documents. Use Deny if they are not acceptable.') }}</p>
            @endif
        </div>
    </div>
</div>
<div id="offcanvasOverlay" class="offcanvas-overlay"></div>
