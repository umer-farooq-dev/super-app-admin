<div data-rx-pane="summary">
<div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3 mb-3">
    <h3 class="mb-0">{{ translate('Prescription Request') }}</h3>
    <button type="button" class="btn-close rx-offcanvas-close border-0 bg-transparent" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
</div>
<div class="px-3 {{ $assignableStores->isNotEmpty() ? 'rx-pane-body' : 'pb-3' }}">
    <div class="rx-panel mb-3">
        <h5 class="mb-3">{{ translate('Prescription Request Summary') }}</h5>

        {{-- Label | value rows: the old "Label: value" lines ran together into one grey block. --}}
        <dl class="rx-facts">
            <div class="rx-facts__row">
                <dt>{{ translate('messages.Request Date') }}</dt>
                <dd>{{ \App\CentralLogics\Helpers::time_date_format($prescriptionRequest->created_at) }}</dd>
            </div>
            <div class="rx-facts__row">
                <dt>{{ translate('messages.Request Type') }}</dt>
                <dd>{{ $prescriptionRequest->order_type === 'take_away' ? translate('messages.Take Away') : translate('messages.Home Delivery') }}</dd>
            </div>
            <div class="rx-facts__row">
                <dt>{{ translate('messages.Status') }}</dt>
                <dd>@include('vendor-views.prescription-request.partials._status-badge', ['status' => $prescriptionRequest->status])</dd>
            </div>
            @if ($prescriptionRequest->instructions)
                <div class="rx-facts__row">
                    <dt>{{ translate('messages.Customer Note') }}</dt>
                    <dd>{{ $prescriptionRequest->instructions }}</dd>
                </div>
            @endif
        </dl>

        @if ($prescriptionRequest->address['address'] ?? null)
            <dl class="rx-facts rx-facts--group">
                <div class="rx-facts__row">
                    <dt>{{ translate('messages.Delivery Address') }}</dt>
                    <dd>{{ $prescriptionRequest->address['address'] }}</dd>
                </div>
                @if ($prescriptionRequest->address['area_name'] ?? null)
                    <div class="rx-facts__row">
                        <dt>{{ translate('messages.Area/ZIP Code') }}</dt>
                        <dd>{{ $prescriptionRequest->address['area_name'] }}</dd>
                    </div>
                @endif
                @if ($prescriptionRequest->address['delivery_instruction'] ?? null)
                    <div class="rx-facts__row">
                        <dt>{{ translate('messages.Delivery Instruction') }}</dt>
                        <dd>{{ $prescriptionRequest->address['delivery_instruction'] }}</dd>
                    </div>
                @endif
            </dl>
        @endif

        <div class="my-3">
            @include('admin-views.prescription-request.partials._image-slider', ['images' => $prescriptionRequest->imageUrls()])
        </div>

        <div class="rx-card">
            <h6 class="mb-2">{{ translate('messages.Customer Info') }}</h6>
            <div class="d-flex align-items-center gap-2">
                <img class="rx-avatar" src="{{ $prescriptionRequest->customer?->image_full_url ?? asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="">
                <div class="rx-customer rx-customer--wide">
                    <div class="text-title rx-customer-name">{{ trim(($prescriptionRequest->customer?->f_name ?? '').' '.($prescriptionRequest->customer?->l_name ?? '')) }}</div>
                    <div class="fs-12 text-muted rx-customer-name">{{ $prescriptionRequest->customer?->phone }}@if ($prescriptionRequest->customer?->email) | {{ $prescriptionRequest->customer->email }}@endif</div>
                </div>
            </div>
        </div>
    </div>

    @if ($offers)
        <h5 class="mb-2">{{ translate('messages.Offered Stores') }}</h5>
        @foreach ($prescriptionRequest->offers as $index => $offerModel)
            <div class="rx-card border mb-2">
                <div class="d-flex justify-content-between align-items-center gap-2">
                    @include('admin-views.prescription-request.partials._store-card', ['store' => $offerModel->store])
                    <a href="javascript:" class="rx-offcanvas-open" data-url="{{ route('admin.prescription-request.offer', [$prescriptionRequest->id, $offerModel->id]) }}" title="{{ translate('messages.View') }}"><i class="tio-arrow-forward"></i></a>
                </div>
                <div class="fs-12 text-center mt-2">
                    {{ translate('messages.Available Item') }}: {{ $offers[$index]['available_count'] }}
                    @if ($offers[$index]['unavailable_count']) | {{ translate('messages.Unavailable Item') }}: {{ $offers[$index]['unavailable_count'] }}@endif
                    @if ($offers[$index]['alternative_count']) | {{ translate('messages.Alternative Item') }}: {{ $offers[$index]['alternative_count'] }}@endif
                </div>
            </div>
        @endforeach
    @elseif ($prescriptionRequest->assignedStore)
        <h5 class="mb-2">{{ translate('messages.Assigned Store') }}</h5>
        <div class="rx-card border">
            @include('admin-views.prescription-request.partials._store-card', ['store' => $prescriptionRequest->assignedStore])
            <div class="fs-12 text-center text-muted mt-2">{{ translate('messages.No Item Selected Yet') }}</div>
        </div>
    @elseif ($prescriptionRequest->status === \App\Models\PrescriptionRequest::STATUS_PENDING)
        <div class="rx-panel text-center text-muted">{{ translate('messages.No pharmacy in this zone accepts prescription requests right now') }}</div>
    @endif
</div>
@if ($assignableStores->isNotEmpty())
    <div class="offcanvas-footer p-3 d-flex align-items-center justify-content-center gap-3">
        <button type="button" class="btn w-100 btn--primary" data-rx-pane-open="assign">{{ translate('messages.Add Store') }}</button>
    </div>
@endif
</div>

@if ($assignableStores->isNotEmpty())
    <form action="{{ route('admin.prescription-request.assign', [$prescriptionRequest->id]) }}" method="post" class="d-none" data-rx-pane="assign" id="rx-assign-form">
        @csrf
        <div class="custom-offcanvas-header bg--secondary d-flex justify-content-between align-items-center px-3 py-3 mb-3">
            <h3 class="mb-0">{{ translate('messages.Add Store') }}</h3>
            <button type="button" class="btn-close border-0 bg-transparent" data-rx-pane-open="summary" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
        </div>
        <div class="px-3 rx-pane-body">
            <div class="rx-panel">
                <label class="form-label" for="rx-assign-store">
                    {{ translate('messages.Select Store') }} <span class="text-danger">*</span>
                    <i class="tio-info text-muted" data-toggle="tooltip" title="{{ translate('messages.Only pharmacies in this zone that accept prescription requests are listed') }}"></i>
                </label>
                <select name="store_id" id="rx-assign-store" class="form-control js-select2-custom" required>
                    <option value="">{{ translate('messages.Select Store') }}</option>
                    @foreach ($assignableStores as $store)
                        <option value="{{ $store->id }}">{{ $store->name }}{{ $store->phone ? ' ('.$store->phone.')' : '' }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="offcanvas-footer p-3 d-flex align-items-center justify-content-center gap-3">
            <button type="reset" class="btn w-100 btn--reset">{{ translate('messages.Reset') }}</button>
            <button type="submit" class="btn w-100 btn--primary">{{ translate('messages.Add') }}</button>
        </div>
    </form>
@endif
