@php($active_tab = request()->route('tab') ?? 'info')
@if ($deliveryMan->application_status == 'approved')
<div class="js-nav-scroller hs-nav-scroller-horizontal">
    <ul class="nav nav-tabs nav--tabs nav--pills border-0 mb-0">
        <li class="nav-item">
            <a class="nav-link {{ $active_tab == 'info' ? 'active' : '' }}"
                href="{{ route('admin.users.delivery-man.preview', ['id' => $deliveryMan->id, 'tab' => 'info']) }}"
                aria-disabled="true">{{ translate('messages.Information') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $active_tab == 'transaction' ? 'active' : '' }}"
                href="{{ route('admin.users.delivery-man.preview', ['id' => $deliveryMan->id, 'tab' => 'transaction']) }}"
                aria-disabled="true">{{ translate('messages.Transaction') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $active_tab == 'order_list' ? 'active' : '' }}"
                href="{{ route('admin.users.delivery-man.preview', ['id' => $deliveryMan->id, 'tab' => 'order_list']) }}"
                aria-disabled="true">{{ translate('Order list') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $active_tab == 'conversation' ? 'active' : '' }}"
                href="{{ route('admin.users.delivery-man.preview', ['id' => $deliveryMan->id, 'tab' => 'conversation']) }}"
                aria-disabled="true">{{ translate('messages.Conversations') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $active_tab == 'disbursement' ? 'active' : '' }}"
                href="{{ route('admin.users.delivery-man.preview', ['id' => $deliveryMan->id, 'tab' => 'disbursement']) }}"
                aria-disabled="true">{{ translate('messages.disbursements') }}</a>
        </li>
        @if ($deliveryMan->earning)
        <li class="nav-item">
            <a class="nav-link {{ $active_tab == 'loyalty-point' ? 'active' : '' }}"
                href="{{ route('admin.users.delivery-man.preview', ['id' => $deliveryMan->id, 'tab' => 'loyalty-point']) }}"
                aria-disabled="true">{{ translate('Loyalty points') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $active_tab == 'referal-earn' ? 'active' : '' }}"
                href="{{ route('admin.users.delivery-man.preview', ['id' => $deliveryMan->id, 'tab' => 'referal-earn']) }}"
                aria-disabled="true">{{ translate('Refer & Earn') }}</a>
        </li>
        @endif
    </ul>
</div>
@endif
