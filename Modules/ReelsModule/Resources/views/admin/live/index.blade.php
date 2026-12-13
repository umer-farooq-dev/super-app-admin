@extends('layouts.admin.app')

@section('title', translate('Live Selling Moderation & Server Setup'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('SuperApp Live Selling Server & Kill-Switch') }}</span>
            </h1>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.reels.live.index') }}" class="btn btn-sm btn-outline-secondary">{{ translate('All') }}</a>
                <a href="{{ route('admin.reels.live.index', ['status' => 'live']) }}" class="btn btn-sm btn-outline-danger">{{ translate('Live Now') }}</a>
                <a href="{{ route('admin.reels.live.index', ['status' => 'killed_by_admin']) }}" class="btn btn-sm btn-outline-dark">{{ translate('Killed') }}</a>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h5 class="card-title mb-0">{{ translate('Live Streaming Server Configuration (Self-Hosted VPS / Cloud)') }}</h5>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.reels.live.config.update') }}" method="post">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="input-label">{{ translate('Streaming Provider') }}</label>
                            <select name="superapp_live_provider" class="form-control" required>
                                <option value="livekit_self_hosted" {{ $liveConfig['provider'] === 'livekit_self_hosted' ? 'selected' : '' }}>LiveKit (Self-Hosted VPS)</option>
                                <option value="srs_self_hosted" {{ $liveConfig['provider'] === 'srs_self_hosted' ? 'selected' : '' }}>SRS (Self-Hosted VPS)</option>
                                <option value="agora" {{ $liveConfig['provider'] === 'agora' ? 'selected' : '' }}>Agora (Cloud SDK)</option>
                                <option value="zegocloud" {{ $liveConfig['provider'] === 'zegocloud' ? 'selected' : '' }}>ZegoCloud (Cloud SDK)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="input-label">{{ translate('Server URL (HTTPS)') }}</label>
                            <input type="text" name="superapp_live_server_url" value="{{ $liveConfig['server_url'] }}" class="form-control" placeholder="https://live.yourdomain.com">
                        </div>
                        <div class="col-md-4">
                            <label class="input-label">{{ translate('WebSocket URL (WSS)') }}</label>
                            <input type="text" name="superapp_live_ws_url" value="{{ $liveConfig['ws_url'] }}" class="form-control" placeholder="wss://live.yourdomain.com">
                        </div>
                        <div class="col-md-4">
                            <label class="input-label">{{ translate('RTMP Ingest URL') }}</label>
                            <input type="text" name="superapp_live_rtmp_ingest_url" value="{{ $liveConfig['rtmp_ingest_url'] }}" class="form-control" placeholder="rtmp://live.yourdomain.com/live">
                        </div>
                        <div class="col-md-4">
                            <label class="input-label">{{ translate('HLS Playback Base URL') }}</label>
                            <input type="text" name="superapp_live_hls_base_url" value="{{ $liveConfig['hls_base_url'] }}" class="form-control" placeholder="https://live.yourdomain.com/hls">
                        </div>
                        <div class="col-md-4">
                            <label class="input-label">{{ translate('Max Pinned Products per Live') }}</label>
                            <input type="number" min="1" max="30" name="superapp_live_max_pinned_items" value="{{ $liveConfig['max_pinned_items'] }}" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="input-label">{{ translate('API Key / App ID') }}</label>
                            <input type="text" name="superapp_live_api_key" value="{{ $liveConfig['api_key'] }}" class="form-control" placeholder="LiveKit / SRS / Agora Key">
                        </div>
                        <div class="col-md-4">
                            <label class="input-label">{{ translate('API Secret / Token Secret') }}</label>
                            <input type="password" name="superapp_live_api_secret" value="{{ $liveConfig['api_secret'] }}" class="form-control" placeholder="Secret Key (never exposed via API)">
                        </div>
                        <div class="col-md-4 d-flex align-items-end justify-content-end">
                            <button type="submit" class="btn btn--primary">{{ translate('Save Server Configuration') }}</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered card-table">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('Title') }}</th>
                            <th>{{ translate('Host') }}</th>
                            <th>{{ translate('Channel') }}</th>
                            <th>{{ translate('Pinned Items') }}</th>
                            <th>{{ translate('Viewers') }}</th>
                            <th>{{ translate('Status') }}</th>
                            <th class="text-center">{{ translate('Kill-Switch') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($streams as $stream)
                            <tr>
                                <td><strong>{{ $stream->title }}</strong></td>
                                <td>{{ $stream->host_type }} #{{ $stream->host_id }}</td>
                                <td><code>{{ $stream->channel_name }}</code></td>
                                <td>{{ $stream->pinned_items_count }}</td>
                                <td>{{ $stream->viewer_count }}</td>
                                <td>
                                    <span class="badge {{ $stream->status === 'live' ? 'badge-soft-danger' : 'badge-soft-secondary' }}">
                                        {{ $stream->status }}
                                    </span>
                                </td>
                                <td class="text-center">
                                    @if($stream->status === 'live')
                                        <form action="{{ route('admin.reels.live.kill', $stream->id) }}" method="post" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="kill_reason" value="Terminated by SuperApp Admin">
                                            <button type="submit" class="btn btn-sm btn-danger">{{ translate('Kill Stream') }}</button>
                                        </form>
                                    @else
                                        <span class="text-muted">{{ $stream->kill_reason ?? '-' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-4">{{ translate('No live streams found') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer">{{ $streams->links() }}</div>
        </div>
    </div>
@endsection
