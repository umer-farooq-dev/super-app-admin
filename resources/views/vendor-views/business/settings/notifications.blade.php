@extends('layouts.vendor.app')

@section('title', translate('Notification setup'))

{{-- The vendor's notification choices (decision #23): the topics every store kind shares, once, then each kind's own. --}}
@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title"><i class="tio-notifications-outlined"></i> <span>{{ translate('Notification setup') }}</span></h1>
            <p class="page-header-desc mb-0">{{ translate('These choices apply to all your stores.') }}</p>
        </div>

        @forelse($groups as $type => $rows)
            <div class="card mb-3">
                @if($groups->count() > 1)
                    <div class="card-header"><h5 class="card-title">{{ $labels[$type] }}</h5></div>
                @endif
                <div class="table-responsive">
                    <table class="table table-borderless table-thead-bordered table-align-middle card-table">
                        <thead class="thead-light">
                        <tr>
                            <th>{{ translate('Topic') }}</th>
                            <th class="text-center">{{ translate('Push notification') }}</th>
                            <th class="text-center">{{ translate('Mail') }}</th>
                            <th class="text-center">{{ translate('SMS') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <td>
                                    <span class="d-block font-semibold text-title">{{ translate($row->title) }}</span>
                                    <span class="d-block fs-12 text-muted">{{ translate($row->sub_title) }}</span>
                                </td>
                                @foreach(['push_notification_status', 'mail_status', 'sms_status'] as $channel)
                                    <td class="text-center">
                                        @if($row->{$channel} === 'disable')
                                            <span class="text-muted">—</span>
                                        @else
                                            <a href="{{ route('vendor.business.settings.notification-toggle', [$type, $row->key, $channel]) }}"
                                               class="toggle-switch toggle-switch-sm d-inline-flex mb-0">
                                                <input type="checkbox" class="toggle-switch-input" {{ $row->{$channel} === 'active' ? 'checked' : '' }} tabindex="-1">
                                                <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                            </a>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="card">
                <div class="card-body text-center py-5 empty--data">
                    <img src="{{ asset('public/assets/admin/img/empty.png') }}" alt="">
                    <p class="text-muted mt-3">{{ translate('Notification settings appear once you have a store.') }}</p>
                </div>
            </div>
        @endforelse
    </div>
@endsection
