@extends('layouts.vendor.app')

@section('title', translate('Notifications'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h1 class="page-header-title">
                    <span class="page-header-icon">
                        <i class="tio-notifications-on-outlined"></i>
                    </span>
                    <span>{{ translate('Notifications') }}</span>
                    <span class="badge badge-soft-secondary ml-2">{{ $notifications->total() }}</span>
                </h1>
                <p class="page-header-text m-0">{{ $scopeLabel }}</p>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                @if ($rows->isEmpty())
                    <div class="text-center p-5">
                        <img class="mb-3" width="100"
                             src="{{ asset('public/assets/admin/img/notification.png') }}"
                             alt="{{ translate('Notifications') }}">
                        <h5>{{ translate('messages.No notification found') }}</h5>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-borderless table-thead-bordered table-align-middle">
                            <thead class="thead-light">
                                <tr>
                                    <th>{{ translate('SL') }}</th>
                                    <th>{{ translate('Notification') }}</th>
                                    @if ($isBusiness)
                                        <th>{{ translate('Store') }}</th>
                                    @endif
                                    <th>{{ translate('messages.Time') }}</th>
                                    <th class="text-center">{{ translate('messages.Action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $key => $row)
                                    <tr>
                                        <td>{{ $notifications->firstItem() + $key }}</td>
                                        <td>
                                            <div class="font-weight-bold">{{ $row['title'] }}</div>
                                            <div class="text-muted small">{{ $row['description'] }}</div>
                                        </td>
                                        @if ($isBusiness)
                                            <td>
                                                @if ($row['is_store_specific'])
                                                    <span class="badge badge-soft-info">
                                                        {{ $row['store_name'] ?? translate('messages.Store') }}
                                                    </span>
                                                @else
                                                    <span class="badge badge-soft-dark">
                                                        {{ translate('messages.Business') }}
                                                    </span>
                                                @endif
                                            </td>
                                        @endif
                                        <td class="text-nowrap">{{ $row['created_at'] }}</td>
                                        <td class="text-center">
                                            <a href="{{ $row['action_url'] }}"
                                               class="btn btn-sm btn-outline-primary">
                                                {{ $row['action_label'] }}
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if ($notifications->hasPages())
                <div class="card-footer">
                    <div class="d-flex justify-content-center">
                        {!! $notifications->links() !!}
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
