{{--
    Admin → Customer details: "Necessary Identity Document" (Figma admin 28932:5519) — the
    customer's driving licence and identity document for self-driven trips. Shown only when the
    customer has uploaded any; read-only, because customers add and update them from the app / web,
    so this always shows the current files.
    @param \App\Models\User $customer
--}}
@php($customerDocuments = app(\Modules\Rental\Services\Trip\RentalCustomerDocumentService::class)->forUser($customer->id)->sortBy(fn ($document) => $document->type === 'driving_license' ? 0 : 1)->values())
@if ($customerDocuments->isNotEmpty())
    <div class="mdb-card cvw-card mt-3">
        <div class="mdb-card__head">
            <div class="mdb-card__heading">
                <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-user"></i></span>
                <h2 class="mdb-card__title">{{ translate('Necessary identity document') }}</h2>
            </div>
        </div>
        <div class="p-3">
            <div class="row g-3">
                @foreach ($customerDocuments as $document)
                    @php($isLicence = $document->type === 'driving_license')
                    <div class="col-12">
                        <div class="bg-light rounded p-3 h-100">
                            <div class="row g-3 align-items-start">
                                <div class="col-12">
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <h5 class="mb-0 text-title">{{ $isLicence ? \Modules\Rental\Support\RentalCustomerDocuments::label($document->type) : translate('Identity document') }}</h5>
                                        @if ($document->isExpired())
                                            <span class="badge badge-soft-danger">{{ translate('Expired') }}</span>
                                        @elseif ($document->status === 'approved')
                                            <span class="badge badge-soft-success">{{ translate('Approved') }}</span>
                                        @else
                                            <span class="badge badge-soft-warning">{{ translate('Not reviewed') }}</span>
                                        @endif
                                    </div>
                                    <div class="fs-13">
                                        @unless ($isLicence)
                                            <div class="d-flex flex-wrap gap-2 mb-1">
                                                <span class="text-muted text-nowrap">{{ translate('Identity type') }}</span>
                                                <span class="text-title text-break">: {{ \Modules\Rental\Support\RentalCustomerDocuments::label($document->type) }}</span>
                                            </div>
                                        @endunless
                                        <div class="d-flex flex-wrap gap-2 mb-1">
                                            <span class="text-muted text-nowrap">{{ \Modules\Rental\Support\RentalCustomerDocuments::numberLabel($document->type) }}</span>
                                            <span class="text-title text-break">: {{ $document->number }}</span>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <span class="text-muted text-nowrap">{{ translate('Expiry date') }}</span>
                                            <span class="text-title text-break {{ $document->isExpired() ? 'text-danger' : '' }}">: {{ $document->expiry_date->format('d M Y') }}</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <div class="bg-white rounded p-2">
                                        @include('rental::shared._customer-document-files', ['document' => $document, 'height' => 72])
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="fs-12 text-muted mt-3 mb-0">{{ translate('The customer adds and updates these from the app or website.') }}</p>
        </div>
    </div>
@endif
