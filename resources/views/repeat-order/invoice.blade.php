@extends($layout)

@section('title', translate('messages.Invoice'))

@push('css_or_js')
    <style type="text/css" media="print">
        @page { size: auto; margin: 0; }
    </style>
@endpush

@section('content')
    <div class="content container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
            <a href="{{ route($routes['repeat'], ['id' => $root->id]) }}" class="text-primary"><i class="tio-arrow-backward"></i> {{ translate('Back to repeat order') }}</a>
            <button type="button" class="btn btn--primary" id="print-repeat-invoice"><i class="tio-print"></i> {{ translate('messages.Print invoice') }}</button>
        </div>

        <div class="card" id="repeat-invoice">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-3 border-bottom pb-3 mb-3">
                    <div>
                        @if ($root->store)
                            <img class="avatar avatar-lg rounded mb-2" src="{{ $root->store->logo_full_url }}" alt="">
                            <h4 class="mb-1">{{ $root->store->name }}</h4>
                            <div class="fs-12">{{ $root->store->address }}</div>
                            <div class="fs-12">{{ $root->store->phone }}</div>
                        @endif
                    </div>
                    <div class="text-right">
                        <h3 class="mb-1">{{ translate('messages.Invoice') }}</h3>
                        <div class="fs-14 font-weight-bold">{{ translate('Repeat order') }} #{{ $root->repeatRootId() }}</div>
                        <div class="fs-12">{{ translate('Order date') }} : {{ $orderDate }}</div>
                    </div>
                </div>

                <div class="row fs-12 mb-3">
                    <div class="col-md-6 mb-2">
                        <h6 class="mb-2">{{ translate('Customer') }}</h6>
                        <div>{{ $address['contact_person_name'] ?? '' }}</div>
                        <div>{{ $address['contact_person_number'] ?? '' }}</div>
                        <div>{{ $address['address'] ?? '' }}</div>
                    </div>
                    <div class="col-md-6 mb-2">
                        <h6 class="mb-2">{{ translate('Repeat details') }}</h6>
                        <div>{{ translate('Order type') }} : {{ $repeatTypeLabel }}</div>
                        <div>{{ translate('Total order') }} : {{ $summary['total_orders'] }}</div>
                        <div>{{ translate('Order date range') }} : {{ $dateRange }}</div>
                        <div>{{ translate('Time') }} : {{ $time ?? translate('Varies by date') }}</div>
                        <div>{{ translate('Payment method') }} : {{ translate('messages.cash_on_delivery') }} ({{ $paymentLabels[$paymentStatus] }})</div>
                    </div>
                </div>

                <h6 class="mb-2">{{ translate('Items per order') }}</h6>
                <table class="table table-bordered table-sm fs-12 mb-4">
                    <thead class="thead-light">
                        <tr>
                            <th>#</th>
                            <th>{{ translate('Item details') }}</th>
                            <th class="text-center">{{ translate('Qty') }}</th>
                            <th class="text-right">{{ translate('Price') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $line['name'] }} @if ($line['variant'])({{ $line['variant'] }})@endif</td>
                                <td class="text-center">{{ $line['quantity'] }}</td>
                                <td class="text-right">{{ \App\CentralLogics\Helpers::format_currency($line['price']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <h6 class="mb-2">{{ translate('Orders') }}</h6>
                <table class="table table-bordered table-sm fs-12 mb-3">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('Order ID') }}</th>
                            <th>{{ translate('Scheduled at') }}</th>
                            <th>{{ translate('messages.Status') }}</th>
                            <th class="text-right">{{ translate('Amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($series as $delivery)
                            <tr>
                                <td>#{{ $delivery->display_id }}</td>
                                <td>{{ $dates[$delivery->id]->format('d M Y h:i a') }}</td>
                                <td>{{ $statusLabels[$delivery->order_status] ?? $delivery->order_status }}</td>
                                <td class="text-right">
                                    {{ \App\CentralLogics\Helpers::format_currency($delivery->order_amount) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <dl class="row justify-content-end text-right fs-14 mb-0">
                    <dt class="col-8 font-weight-normal">{{ translate('Total order') }} :</dt>
                    <dd class="col-4">{{ $summary['total_orders'] }}</dd>
                    <dt class="col-8 border-top pt-2">{{ translate('Total') }} :</dt>
                    <dd class="col-4 border-top pt-2 font-weight-bold">{{ \App\CentralLogics\Helpers::format_currency($summary['total_amount']) }}</dd>
                </dl>
            </div>
        </div>
    </div>
@endsection

@push('script_2')
    <script>
        "use strict";
        $('#print-repeat-invoice').on('click', function () {
            let original = document.body.innerHTML;
            document.body.innerHTML = document.getElementById('repeat-invoice').outerHTML;
            window.print();
            document.body.innerHTML = original;
            location.reload();
        });
    </script>
@endpush
