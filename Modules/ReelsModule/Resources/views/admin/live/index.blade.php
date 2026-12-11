@extends('layouts.admin.app')

@section('title', translate('Live Selling Moderation'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('SuperApp Live Selling Moderation & Kill-Switch') }}</span>
            </h1>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.reels.live.index') }}" class="btn btn-sm btn-outline-secondary">{{ translate('All') }}</a>
                <a href="{{ route('admin.reels.live.index', ['status' => 'live']) }}" class="btn btn-sm btn-outline-danger">{{ translate('Live Now') }}</a>
                <a href="{{ route('admin.reels.live.index', ['status' => 'killed_by_admin']) }}" class="btn btn-sm btn-outline-dark">{{ translate('Killed') }}</a>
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
