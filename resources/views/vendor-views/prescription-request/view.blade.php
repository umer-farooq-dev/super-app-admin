@extends('layouts.vendor.app')

@section('title', translate('Prescription Request Details'))

@include('vendor-views.prescription-request.partials._page-assets')

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex align-items-center gap-2">
            <h1 class="page-header-title mb-0">{{ translate('Prescription Request Details') }}</h1>
            @include('vendor-views.prescription-request.partials._status-badge', ['status' => $detail['status']])
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <img class="rx-avatar" src="{{ $detail['customer']['image_full_url'] ?? asset('public/assets/admin/img/160x160/img1.jpg') }}" alt="">
                        <div>
                            <div class="text-title font-weight-bold">{{ $detail['customer']['name'] }}</div>
                            <div class="fs-12">{{ $detail['customer']['phone'] }}</div>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="fs-12 text-muted">{{ translate('messages.Request Placed on') }}</div>
                        <div class="text-title">{{ \App\CentralLogics\Helpers::time_date_format($detail['created_at']) }}</div>
                    </div>
                </div>

                <div class="rx-info d-flex flex-wrap gap-4 mb-3">
                    <div>
                        <div class="fs-12 text-muted">{{ translate('messages.Request Type') }}</div>
                        <div class="text-title">{{ $detail['order_type'] === 'take_away' ? translate('messages.Take Away') : translate('messages.Home Delivery') }}</div>
                    </div>
                    @if ($detail['address'])
                        <div>
                            <div class="fs-12 text-muted">{{ translate('messages.Delivery Address') }}</div>
                            <div class="text-title">{{ $detail['address']['address'] ?? '' }}</div>
                        </div>
                        @if ($detail['address']['area_name'] ?? null)
                            <div>
                                <div class="fs-12 text-muted">{{ translate('messages.Area/ZIP Code') }}</div>
                                <div class="text-title">{{ $detail['address']['area_name'] }}</div>
                            </div>
                        @endif
                        @if ($detail['address']['delivery_instruction'] ?? null)
                            <div>
                                <div class="fs-12 text-muted">{{ translate('messages.Delivery Instruction') }}</div>
                                <div class="text-title">{{ $detail['address']['delivery_instruction'] }}</div>
                            </div>
                        @endif
                    @endif
                    @if ($detail['instructions'])
                        <div>
                            <div class="fs-12 text-muted">{{ translate('messages.Order Instructions') }}</div>
                            <div class="text-title">{{ $detail['instructions'] }}</div>
                        </div>
                    @endif
                </div>

                <div class="row g-3">
                    <div class="col-lg-5">
                        @include('admin-views.prescription-request.partials._image-slider', ['images' => $detail['images']])
                    </div>
                    <div class="col-lg-7">
                        @if ($detail['offer'])
                            @include('vendor-views.prescription-request.partials._offer-readonly', ['offer' => $detail['offer']])
                        @elseif ($detail['can_submit_offer'])
                            @include('vendor-views.prescription-request.partials._offer-builder')
                        @else
                            <div class="rx-panel text-center text-muted">{{ $detail['offer_blocked_reason'] }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @if (! $detail['offer'] && $detail['can_submit_offer'])
            <div class="d-flex justify-content-end gap-2">
                <a href="{{ route('vendor.prescription-request.list') }}" class="btn btn--reset">{{ translate('messages.Cancel') }}</a>
                <button type="button" class="btn btn--primary" id="rx-submit-offer">{{ translate('messages.Submit') }}</button>
            </div>
        @endif
    </div>
@endsection
