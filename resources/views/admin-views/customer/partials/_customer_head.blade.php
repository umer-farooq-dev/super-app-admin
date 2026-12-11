{{-- Page header for every customer tab: the customer's name leads, the id is a small chip. --}}
<div class="page-header d-print-none">
    <div class="row align-items-center">
        <div class="col-sm mb-2 mb-sm-0">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/group.svg') }}" alt="">
                </span>
                <span>
                    {{ $customer['f_name'] ? trim($customer['f_name'] . ' ' . $customer['l_name']) : translate('Customer ID') . ' #' . $customer['id'] }}
                    @if ($customer['f_name'])
                        <span class="badge badge-soft-dark ml-2">#{{ $customer['id'] }}</span>
                    @endif
                </span>
            </h1>
        </div>
    </div>
</div>
