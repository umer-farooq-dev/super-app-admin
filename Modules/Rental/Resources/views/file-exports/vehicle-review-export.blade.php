{{-- Review table export: `columns` (VehicleReviewExport) repeats the columns of the table it came from. --}}
@php($columns = $data['columns'] ?? \Modules\Rental\Exports\VehicleReviewExport::ADMIN_LIST)
@php($titles = [
    'sl' => translate('messages.SL'),
    'review_id' => translate('Review ID'),
    'vehicle' => translate('messages.Vehicle'),
    'customer' => translate('messages.Customer'),
    'reviewer' => translate('messages.Reviewer'),
    'review' => translate('messages.review'),
    'date' => translate('messages.Date'),
    'reply' => translate('Provider reply'),
    'reply_date' => translate('messages.Reply date'),
    'status' => translate('messages.Status'),
])
<div class="row">
    <div class="col-lg-12 text-center "><h1 > {{translate('Review list')}}
    </h1></div>
    <div class="col-lg-12">

    <table>
        <thead>
            <tr>
                <th>{{ translate('Filter criteria') }}</th>
                <th></th>
                <th>
                    {{ translate('Search bar content')  }}: {{ $data['search'] ?? translate('N/A') }}
                    @if (! empty($data['vehicleName']))
                        <br> {{ translate('messages.Vehicle') }}: {{ $data['vehicleName'] }}
                    @endif
                </th>
                <th> </th>
                </tr>

        <tr>
            @foreach ($columns as $column)
                <th>{{ $titles[$column] }}</th>
            @endforeach
        </tr>
        </thead>
        <tbody>
        @foreach($data['data'] as $key => $review)
            <tr>
                @foreach ($columns as $column)
                    <td>
                        @switch($column)
                            @case('sl') {{ $loop->parent->index + 1 }} @break
                            @case('review_id') {{ $review->review_id ?? $review->id }} @break
                            @case('vehicle')
                                {{ $review?->vehicle?->name ?? translate('messages.Vehicle deleted') }}{{ $review->trip_id ? ' (' . translate('Trip ID') . ' #' . $review->trip_id . ')' : '' }}
                                @break
                            @case('customer')
                            @case('reviewer')
                                {{ $review?->customer?->fullName ?? translate('messages.Customer not found') }}{{ $review?->customer?->phone ? ' (' . $review->customer->phone . ')' : '' }}
                                @break
                            @case('review') {{ $review->rating }} &#9733;{{ $review->comment ? ' - ' . $review->comment : '' }} @break
                            @case('date') {{ \App\CentralLogics\Helpers::date_format($review->created_at) }} {{ \App\CentralLogics\Helpers::time_format($review->created_at) }} @break
                            @case('reply') {{ $review->reply ?: translate('Not replied yet') }} @break
                            @case('reply_date')
                                {{ $review->reply && $review->replied_at ? \App\CentralLogics\Helpers::date_format($review->replied_at) . ' ' . \App\CentralLogics\Helpers::time_format($review->replied_at) : translate('messages.Not replied yet') }}
                                @break
                            @case('status') {{ $review->status == 1 ? translate('messages.Active') : translate('messages.Inactive') }} @break
                        @endswitch
                    </td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
