@php
    $sdb_method_fields = json_decode($detail->withdraw_method?->method_fields ?? '[]', true) ?: [];
    $sdb_owner_name = trim($owner_name ?? '');
    $sdb_owner_email = $owner_email ?? null;
@endphp

<div class="modal fade sdb-modal" id="payment-info-{{ $detail->id }}" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon" aria-hidden="true"><i class="tio-receipt-outlined"></i></span>
                <div>
                    <h2 class="modal-title sdb-modal__title">{{ translate('Payment information') }}</h2>
                    <div class="sdb-modal__meta">
                        <span>{{ translate('Disbursement ID') }} <strong>#{{ $detail->disbursement_id }}</strong></span>
                        @include('admin-views.disbursement.partials._status-pill', ['status' => $detail->status])
                    </div>
                </div>
                <button type="button" class="close payment-modal-close outline-0 modal-header__close"
                        data-dismiss="modal" aria-label="{{ translate('Close') }}"><span class="tio-clear" aria-hidden="true"></span></button>
            </div>

            <div class="modal-body">
                <div class="sdb-panel">
                    <h6 class="sdb-panel__title"><i class="tio-user-outlined"></i> {{ $subject_label }}</h6>
                    <dl class="sdb-dl">
                        <div>
                            <dt>{{ translate('Name') }}</dt>
                            <dd>{{ $subject_name }}</dd>
                        </div>
                        <div>
                            <dt>{{ translate('Contact') }}</dt>
                            <dd>{{ $subject_phone }}</dd>
                        </div>
                    </dl>
                </div>

                @if($sdb_owner_name !== '' || $sdb_owner_email)
                    <div class="sdb-panel">
                        <h6 class="sdb-panel__title"><i class="tio-user-big-outlined"></i> {{ translate('Owner information') }}</h6>
                        <dl class="sdb-dl">
                            <div>
                                <dt>{{ translate('Name') }}</dt>
                                <dd>{{ $sdb_owner_name }}</dd>
                            </div>
                            <div>
                                <dt>{{ translate('email') }}</dt>
                                <dd>{{ $sdb_owner_email }}</dd>
                            </div>
                        </dl>
                    </div>
                @endif

                <div class="sdb-panel">
                    <h6 class="sdb-panel__title"><i class="tio-credit-card"></i> {{ translate('Account information') }}</h6>
                    <dl class="sdb-dl">
                        <div>
                            <dt>{{ translate('Payment method') }}</dt>
                            <dd>{{ $detail->withdraw_method?->method_name ?? translate('messages.N/A') }}</dd>
                        </div>
                        <div>
                            <dt>{{ translate('Amount') }}</dt>
                            <dd class="sdb-dl__amount">{{ \App\CentralLogics\Helpers::format_currency($detail['disbursement_amount']) }}</dd>
                        </div>
                        @foreach($sdb_method_fields as $field => $value)
                            <div>
                                <dt>{{ translate($field) }}</dt>
                                <dd>{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>

            @if(! empty($status_route) && $detail->status != 'completed')
                <div class="modal-footer justify-content-end">
                    @if($detail->status == 'pending')
                        <a href="{{ route($status_route, ['id' => $detail->id, 'status' => 'canceled']) }}" class="btn btn--reset">
                            <i class="tio-clear-circle-outlined"></i> {{ translate('Cancel') }}
                        </a>
                    @endif
                    <a href="{{ route($status_route, ['id' => $detail->id, 'status' => 'completed']) }}" class="btn btn--primary">
                        <i class="tio-checkmark-circle-outlined"></i> {{ translate('Complete') }}
                    </a>
                </div>
            @endif
        </div>
    </div>
</div>
