{{--
    "View Required Documents" under Customer info on a self-driven trip (Figma): opens the
    "Necessary Identity Document" drawer. Shown only when the trip needed documents; always the
    customer's current files (they update them from the app / web). Confirming the trip approves
    them, Deny cancels with a reason.
    @param \Modules\Rental\Entities\Trips $trip
--}}
@if (app(\Modules\Rental\Services\Trip\RentalCustomerDocumentService::class)->tripNeedsDocuments($trip))
    @php($tripDocuments = app(\Modules\Rental\Services\Trip\RentalCustomerDocumentService::class)->forTrip($trip))
    @if ($tripDocuments->isNotEmpty())
        <a href="javascript:" class="offcanvas-trigger text-primary text-underline fs-13 d-inline-block mt-2"
           data-target="#customerDocumentsDrawer">{{ translate('View required documents') }}</a>
        @push('script_2')
            @include('rental::shared._customer-documents-drawer', ['documents' => $tripDocuments, 'confirmNote' => $trip->trip_status === 'pending'])
        @endpush
    @else
        <p class="fs-12 text-danger mt-2 mb-0">{{ translate('The customer has not uploaded the required documents.') }}</p>
    @endif
@endif
