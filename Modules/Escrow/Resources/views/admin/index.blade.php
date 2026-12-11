@extends('layouts.admin.app')

@section('title', translate('Escrow, Burkina Faso Gateways & Intercity Hubs'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('SuperApp Escrow, BF Mobile Money & Intercity Hubs') }}</span>
            </h1>
            <form action="{{ route('admin.escrow.commission') }}" method="post" class="d-flex align-items-center gap-2">
                @csrf
                <label class="mb-0 font-weight-bold">{{ translate('Escrow Commission %') }}</label>
                <input type="number" step="0.1" min="0" max="50" name="superapp_escrow_commission_percent" value="{{ $commissionPercent }}" class="form-control form-control-sm" style="width:90px;">
                <button type="submit" class="btn btn-sm btn--primary">{{ translate('Save') }}</button>
            </form>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h5 class="card-title mb-0">{{ translate('Burkina Faso Mobile Money Gateways') }}</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach($gateways as $gw)
                        <div class="col-md-6 col-lg-4">
                            <form action="{{ route('admin.escrow.gateway.update', $gw->key_name) }}" method="post" class="border rounded p-3 h-100">
                                @csrf
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <strong>{{ $gw->meta['gateway_title'] ?? $gw->key_name }}</strong>
                                    <label class="mb-0"><input type="checkbox" name="is_active" value="1" {{ $gw->is_active ? 'checked' : '' }}> {{ translate('Active') }}</label>
                                </div>
                                <div class="form-group mb-2">
                                    <select name="mode" class="form-control form-control-sm">
                                        <option value="test" {{ $gw->mode === 'test' ? 'selected' : '' }}>Test / Sandbox</option>
                                        <option value="live" {{ $gw->mode === 'live' ? 'selected' : '' }}>Live</option>
                                    </select>
                                </div>
                                <div class="form-group mb-2">
                                    <input type="text" name="site_id" value="{{ $gw->config['site_id'] ?? '' }}" class="form-control form-control-sm" placeholder="Site / Merchant ID">
                                </div>
                                <div class="form-group mb-2">
                                    <input type="text" name="api_key" value="{{ $gw->config['api_key'] ?? '' }}" class="form-control form-control-sm" placeholder="API Key">
                                </div>
                                <div class="form-group mb-2">
                                    <input type="password" name="secret_key" value="{{ $gw->config['secret_key'] ?? '' }}" class="form-control form-control-sm" placeholder="Secret Key">
                                </div>
                                <button type="submit" class="btn btn-sm btn--primary btn-block">{{ translate('Update Gateway') }}</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h5 class="card-title mb-0">{{ translate('Escrow Transactions & Dispute Center') }} ({{ $transactions->total() }})</h5></div>
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered card-table">
                    <thead class="thead-light">
                        <tr>
                            <th>#</th>
                            <th>{{ translate('Gateway') }}</th>
                            <th>{{ translate('Amount (XOF)') }}</th>
                            <th>{{ translate('Net Seller') }}</th>
                            <th>{{ translate('Status') }}</th>
                            <th>{{ translate('Dispute Reason') }}</th>
                            <th class="text-center">{{ translate('Admin Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transactions as $tx)
                            <tr>
                                <td>#{{ $tx->id }}</td>
                                <td><code>{{ $tx->gateway }}</code></td>
                                <td>{{ number_format($tx->amount, 0) }} FCFA</td>
                                <td>{{ number_format($tx->net_seller_amount, 0) }} FCFA</td>
                                <td><span class="badge badge-soft-info">{{ $tx->status }}</span></td>
                                <td>{{ $tx->dispute_reason ?? '-' }}</td>
                                <td class="text-center">
                                    @if(in_array($tx->status, ['held', 'disputed']))
                                        <form action="{{ route('admin.escrow.resolve', [$tx->id, 'released']) }}" method="post" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success">{{ translate('Release') }}</button>
                                        </form>
                                        <form action="{{ route('admin.escrow.resolve', [$tx->id, 'refunded']) }}" method="post" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-warning">{{ translate('Refund') }}</button>
                                        </form>
                                    @else
                                        <span class="text-muted">{{ $tx->admin_resolution_note ?? 'Finalized' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-4">{{ translate('No escrow transactions yet') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer">{{ $transactions->links() }}</div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="card-title mb-0">{{ translate('Ouaga - Bobo Intercity Bus Cargo Hubs') }}</h5></div>
            <div class="card-body">
                <form action="{{ route('admin.escrow.hub.store') }}" method="post" class="row g-2 mb-3">
                    @csrf
                    <div class="col-md-3"><input type="text" name="city_name" class="form-control" placeholder="City (e.g. Ouagadougou)" required></div>
                    <div class="col-md-3"><input type="text" name="hub_name" class="form-control" placeholder="Hub Name" required></div>
                    <div class="col-md-2"><input type="text" name="carrier_name" class="form-control" placeholder="Carrier (STMB/TCV)" required></div>
                    <div class="col-md-2"><input type="number" name="base_fee_xof" class="form-control" placeholder="Fee XOF" value="1500" required></div>
                    <div class="col-md-2"><button type="submit" class="btn btn--primary btn-block">{{ translate('Add Hub') }}</button></div>
                </form>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead><tr><th>City</th><th>Hub</th><th>Carrier</th><th>Fee (XOF)</th></tr></thead>
                        <tbody>
                            @foreach($hubs as $hub)
                                <tr><td>{{ $hub->city_name }}</td><td>{{ $hub->hub_name }}</td><td>{{ $hub->carrier_name }}</td><td>{{ number_format($hub->base_fee_xof, 0) }} FCFA</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
