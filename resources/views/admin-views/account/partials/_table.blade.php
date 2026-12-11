@foreach($account_transaction as $k=>$at)
<tr>
    <td scope="row">{{$k+1}}</td>
    <td>
        @if($at->from_type === 'store' && $at->vendor)
        <a href="{{route('admin.users.vendor.view',[$at->vendor->id])}}">{{ Str::limit(trim($at->vendor->f_name.' '.$at->vendor->l_name), 20, '...') }}</a>
        @elseif($at->deliveryman)
        <a href="{{route('admin.users.delivery-man.preview',[$at->deliveryman->id])}}">{{ $at->deliveryman->f_name }} {{ $at->deliveryman->l_name }}</a>
        @else
            {{translate('No data found')}}
        @endif
    </td>
    <td><label class="text-uppercase">{{$at['from_type']}}</label></td>
    <td>{{$at->created_at->format('Y-m-d '.config('timeformat'))}}</td>
    <td><div class="pl-4">
        {{$at['amount']}}
    </div></td>
    <td><div class="pl-4">
        {{$at['ref']}}
    </div></td>
    <td>
        <div class="btn--container justify-content-center">
            <a href="{{route('admin.transactions.account-transaction.view',[$at['id']])}}"
            class="btn action-btn action-btn--view"><i class="tio-visible-outlined"></i>
            </a>
        </div>
    </td>
</tr>
@endforeach
