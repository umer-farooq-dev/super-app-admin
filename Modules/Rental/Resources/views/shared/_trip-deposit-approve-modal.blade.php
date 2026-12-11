{{--
    "Approve Deposit Request?" (Figma 28932:8030 / 8349): optional deduction amount + reason.
    One modal per page; the button that opens it carries the POST url and the deposit amount:
      data-toggle="modal" data-target="#depositApproveModal"
      data-url="{{ route('admin.rental.trip.deposit-approve', $tripId) }}" data-amount="100"
    Include it inside @push('script_2') (its script needs jQuery).
--}}
<div class="modal fade" id="depositApproveModal" tabindex="-1" role="dialog" aria-labelledby="depositApproveModalLabel">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" method="POST" action="" id="depositApproveForm">
            @csrf
            <div class="modal-header modal-header--pro">
                <span class="modal-header__icon" aria-hidden="true"><i class="tio-car"></i></span>
                <h4 class="modal-title" id="depositApproveModalLabel">{{ translate('Approve deposit request?') }}</h4>
                <button type="button" class="close modal-header__close" data-dismiss="modal" aria-label="Close"><span class="tio-clear" aria-hidden="true"></span></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-center text-muted mb-3">{{ translate('Are you sure you want to approve this security deposit request?') }}</p>
                <label class="toggle-switch h--45px toggle-switch-sm d-flex justify-content-between border rounded px-3 py-0 form-control bg-white mb-3" for="deposit-deduct">
                    <span class="pr-1 d-flex align-items-center switch--label">
                        <span class="line--limit-1">{{ translate('Need to deduct amount?') }}</span>
                    </span>
                    <input type="hidden" name="deduct" value="0">
                    <input type="checkbox" class="toggle-switch-input" value="1" name="deduct" id="deposit-deduct">
                    <span class="toggle-switch-label text">
                        <span class="toggle-switch-indicator"></span>
                    </span>
                </label>
                <div id="deposit-deduct-fields" class="d-none">
                    <div class="form-group">
                        <label class="input-label" for="deposit-deduction-amount">{{ translate('Deduction amount') }} ({{ \App\CentralLogics\Helpers::currency_symbol() }}) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" id="deposit-deduction-amount" name="deduction_amount" class="form-control" placeholder="{{ translate('Ex: 10') }}">
                        <small class="text-muted">{{ translate('Up to the deposit') }}: <span id="deposit-approve-max"></span>. {{ translate('The deducted amount goes to the provider.') }}</small>
                    </div>
                    <div class="form-group mb-0">
                        <label class="input-label" for="deposit-deduction-reason">{{ translate('Deduction reason') }} <span class="text-danger">*</span></label>
                        <textarea id="deposit-deduction-reason" name="deduction_reason" maxlength="1000" rows="3" class="form-control"
                                  placeholder="{{ translate('Enter the reason for deducting the security deposit.') }}"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('Cancel') }}</button>
                <button type="submit" class="btn btn--primary">{{ translate('Approve request') }}</button>
            </div>
        </form>
    </div>
</div>
    <script>
        "use strict";
        $(function () {
            const $modal = $('#depositApproveModal');
            const $fields = $('#deposit-deduct-fields');
            const $amount = $('#deposit-deduction-amount');
            const $reason = $('#deposit-deduction-reason');
            const toggle = (on) => {
                $fields.toggleClass('d-none', !on);
                $amount.prop('required', on);
                $reason.prop('required', on);
            };
            $modal.on('show.bs.modal', function (event) {
                const $button = $(event.relatedTarget);
                const max = parseFloat($button.data('amount')) || 0;
                $('#depositApproveForm').attr('action', $button.data('url'));
                $amount.attr('max', max).val('');
                $reason.val('');
                $('#deposit-approve-max').text($button.data('amount-label') || max);
                $('#deposit-deduct').prop('checked', false);
                toggle(false);
            });
            $('#deposit-deduct').on('change', function () {
                toggle(this.checked);
            });
        });
    </script>
