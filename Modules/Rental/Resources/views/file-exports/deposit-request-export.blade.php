<div class="row">
    <div class="col-lg-12 text-center "><h1>{{ translate('Deposit requests') }}</h1></div>
    <div class="col-lg-12">
        <table>
            <thead>
            <tr>
                <th>{{ translate('Filter criteria') }}</th>
                <th></th>
                <th>
                    {{ translate('Search bar content') }}: {{ $data['search'] ?? translate('N/A') }}
                    · {{ translate('Tab') }}: {{ translate(['all' => 'All request', 'approved' => 'Approved request', 'deducted' => 'Deduct & approve request'][$data['tab']] ?? 'All request') }}
                </th>
                <th></th>
            </tr>
            <tr>
                <th>{{ translate('SL') }}</th>
                <th>{{ translate('Trip ID') }}</th>
                <th>{{ translate('Booking date') }}</th>
                <th>{{ translate('Customer') }}</th>
                <th>{{ translate('Store') }}</th>
                <th>{{ translate('Vehicle quantity') }}</th>
                <th>{{ translate('Trip type') }}</th>
                <th>{{ translate('Claim date') }}</th>
                <th>{{ translate('Deposit amount') }}</th>
                <th>{{ translate('Request method') }}</th>
                <th>{{ translate('Request status') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach($data['data'] as $deposit)
                @php($trip = $deposit->trip)
                <tr>
                    <td>{{ $loop->index + 1 }}</td>
                    <td>{{ $deposit->trip_id }}</td>
                    <td>{{ \App\CentralLogics\Helpers::time_date_format($trip?->created_at) }}</td>
                    <td>{{ $trip?->customer?->fullName ?? ($trip?->user_info['contact_person_name'] ?? translate('messages.Guest user')) }}</td>
                    <td>{{ $trip?->provider?->name }}</td>
                    <td>{{ $trip?->quantity }}</td>
                    <td>{{ \Modules\Rental\Support\RentalTripTypes::label($trip?->trip_type) }} ({{ $trip?->scheduled ? translate('Scheduled') : translate('Instant') }})</td>
                    <td>{{ \App\CentralLogics\Helpers::time_date_format($deposit->claimed_at) }}</td>
                    <td>{{ \App\CentralLogics\Helpers::format_currency($deposit->amount) }}</td>
                    <td>{{ $deposit->claim_method === 'offline' ? translate('Offline payment').' ('.($deposit->claim_info['method_name'] ?? '').')' : translate('Wallet') }}</td>
                    <td>
                        @if ($deposit->status === 'claimed')
                            {{ translate('Under review') }}
                        @elseif ($deposit->deduction_amount > 0)
                            {{ translate('Approved') }} ({{ translate('Deducted') }} {{ \App\CentralLogics\Helpers::format_currency($deposit->deduction_amount) }})
                        @else
                            {{ translate('Approved') }}
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
