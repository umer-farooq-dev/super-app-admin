@extends('layouts.admin.app')

@section('title', translate('SuperApp Monetization, Ads & Seller KYC'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('SuperApp Monetization, Video Ads & Seller KYC') }}</span>
            </h1>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4"><div class="card card-body"><small class="text-muted">Escrow Commissions</small><h3 class="mb-0">{{ number_format($ledger['escrow_commissions'], 0) }} FCFA</h3></div></div>
            <div class="col-md-4"><div class="card card-body"><small class="text-muted">Post Boost Revenue</small><h3 class="mb-0">{{ number_format($ledger['boost_revenue'], 0) }} FCFA</h3></div></div>
            <div class="col-md-4"><div class="card card-body"><small class="text-muted">Approved Ad Budgets</small><h3 class="mb-0">{{ number_format($ledger['ad_budgets'], 0) }} FCFA</h3></div></div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h5 class="card-title mb-0">{{ translate('Post Boost / Lift Packages') }}</h5></div>
            <div class="card-body">
                <form action="{{ route('admin.monetization.package.store') }}" method="post" class="row g-2 mb-3">
                    @csrf
                    <div class="col-md-4"><input type="text" name="name" class="form-control" placeholder="Package Name (e.g. 24h Top Boost)" required></div>
                    <div class="col-md-3"><input type="number" name="duration_hours" class="form-control" placeholder="Hours (24)" value="24" required></div>
                    <div class="col-md-3"><input type="number" name="price_xof" class="form-control" placeholder="Price XOF" value="1000" required></div>
                    <div class="col-md-2"><button type="submit" class="btn btn--primary btn-block">{{ translate('Add Package') }}</button></div>
                </form>
                <table class="table table-sm table-bordered mb-0">
                    <thead><tr><th>Name</th><th>Duration</th><th>Price (XOF)</th><th>Weight</th></tr></thead>
                    <tbody>
                        @foreach($packages as $pkg)
                            <tr><td>{{ $pkg->name }}</td><td>{{ $pkg->duration_hours }}h</td><td>{{ number_format($pkg->price_xof, 0) }} FCFA</td><td>{{ $pkg->priority_weight }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h5 class="card-title mb-0">{{ translate('In-Feed Sponsored Video Ads') }}</h5></div>
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered card-table">
                    <thead class="thead-light"><tr><th>Title</th><th>City / Lang</th><th>Budget (XOF)</th><th>Impr / Clicks</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        @forelse($ads as $ad)
                            <tr>
                                <td>{{ $ad->title }}</td>
                                <td>{{ $ad->target_city ?? 'All' }} / {{ $ad->target_language ?? 'All' }}</td>
                                <td>{{ number_format($ad->budget_xof, 0) }} FCFA</td>
                                <td>{{ $ad->impressions_count }} / {{ $ad->clicks_count }}</td>
                                <td><span class="badge badge-soft-info">{{ $ad->approval_status }}</span></td>
                                <td>
                                    <a href="{{ route('admin.monetization.ad.approval', [$ad->id, 'approved']) }}" class="btn btn-sm btn-outline-success">Approve</a>
                                    <a href="{{ route('admin.monetization.ad.approval', [$ad->id, 'rejected']) }}" class="btn btn-sm btn-outline-danger">Reject</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-3">No sponsored video ads yet</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">{{ translate('Seller KYC Verification Queue') }}</h5></div>
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered card-table">
                    <thead class="thead-light"><tr><th>User</th><th>Business</th><th>Doc Type / No</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        @forelse($kycs as $kyc)
                            <tr>
                                <td>{{ $kyc->user?->f_name }} {{ $kyc->user?->l_name }}</td>
                                <td>{{ $kyc->business_name ?? '-' }}</td>
                                <td>{{ strtoupper($kyc->document_type) }} — <code>{{ $kyc->document_number }}</code></td>
                                <td><span class="badge badge-soft-info">{{ $kyc->status }}</span></td>
                                <td>
                                    <form action="{{ route('admin.monetization.kyc.update', [$kyc->id, 'approved']) }}" method="post" class="d-inline">@csrf<button class="btn btn-sm btn-success">Verify</button></form>
                                    <form action="{{ route('admin.monetization.kyc.update', [$kyc->id, 'rejected']) }}" method="post" class="d-inline">@csrf<button class="btn btn-sm btn-danger">Reject</button></form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center py-3">No KYC submissions yet</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
