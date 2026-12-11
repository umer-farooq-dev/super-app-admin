@if (session('pickup_zone_prompt'))
    <div class="modal fade setup-prompt-modal" id="pickup-zone-prompt" tabindex="-1" role="dialog" aria-labelledby="pickup-zone-prompt-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header border-0">
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body text-center">
                    <img class="setup-prompt-modal__icon" src="{{ asset('public/assets/admin/img/modal/info-warning.png') }}" alt="">
                    <h4 class="setup-prompt-modal__title" id="pickup-zone-prompt-title">{{ translate('Add a pickup zone') }}</h4>
                    <p class="setup-prompt-modal__text">{{ translate('This provider has no pickup zone yet, so customers who search by pickup zone will not find the new vehicle. Add a pickup zone to make it visible.') }}</p>
                    <a href="{{ session('pickup_zone_prompt') }}" class="btn btn--primary">{{ translate('Add pickup zone') }}</a>
                </div>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.jQuery) {
                window.jQuery('#pickup-zone-prompt').modal('show');
            }
        });
    </script>
@endif
