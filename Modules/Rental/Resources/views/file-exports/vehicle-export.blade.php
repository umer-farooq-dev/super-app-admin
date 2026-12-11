<div class="row">
    <div class="col-lg-12 text-center "><h1 > {{translate('Vehicle list')}}
    </h1></div>
    <div class="col-lg-12">

    <table>
        <thead>
            <tr>
                <th>{{ translate('Filter criteria') }}</th>
                <th></th>
                <th>
                    {{ translate('Search bar content')  }}: {{ $data['search'] ?? translate('N/A') }}
                    @foreach ($data['filters'] ?? [] as $label => $value)
                        <br> {{ $label }}: {{ $value }}
                    @endforeach
                </th>
                <th> </th>
                </tr>


        {{-- The list's own columns, in its order (Action left out). --}}
        @php($showProvider = $data['showProvider'] ?? false)
        <tr>
            <th>{{ translate('SL') }}</th>
            <th>{{ translate('Vehicle information') }}</th>
            @if ($showProvider)
                <th>{{ translate('messages.Vendor info') }}</th>
            @endif
            <th>{{ translate('messages.Category') }}</th>
            <th>{{ translate('messages.Brand') }}</th>
            <th>{{ translate('Total trip') }}</th>
            <th>{{ translate('Trip fare') }}</th>
            <th>{{ translate('New tag') }}</th>
            <th>{{ translate('messages.Status') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($data['data'] as $key => $vehicle)
            @php($startFrom = \Modules\Rental\Support\RentalTripPresenter::startFrom($vehicle))
            <tr>
                <td>{{ $loop->index+1}}</td>
                <td>{{ $vehicle->name }}{{ $vehicle->model ? ' (' . $vehicle->model . ')' : '' }}</td>
                @if ($showProvider)
                    <td>{{ $vehicle?->provider?->name }} {{ $vehicle?->provider?->phone ? '(' . $vehicle->provider->phone . ')' : '' }}</td>
                @endif
                <td>{{ $vehicle?->category?->name }}</td>
                <td>{{ $vehicle?->brand?->name }}</td>
                <td>{{ (int) $vehicle->total_trip }}</td>
                <td>{{ translate('messages.Start from') }}: {{ $startFrom !== null ? \App\CentralLogics\Helpers::format_currency($startFrom) : translate('messages.N/A') }}</td>
                <td>{{ $vehicle->new_tag == 1 ? translate('messages.Yes') : translate('messages.No')  }}</td>
                <td>{{ $vehicle->status == 1 ? translate('messages.Active') : translate('messages.Inactive')  }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
