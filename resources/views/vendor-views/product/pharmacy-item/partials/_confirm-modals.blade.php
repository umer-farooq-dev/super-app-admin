@foreach ([
    'pharmacy-store-item-delete' => [translate('messages.Remove this item from your store?'), translate('messages.Customers will no longer be able to buy it from your store. You can add it again from the gallery.')],
    'pharmacy-item-delete' => [translate('messages.Delete this item request?'), translate('messages.The request and everything you entered for it will be removed.')],
] as $key => [$title, $text])
    <div class="modal fade" id="{{ $key }}-modal">
        <div class="modal-dialog status-warning-modal">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal"><span aria-hidden="true" class="tio-clear"></span></button>
                </div>
                <div class="modal-body pb-5 pt-0">
                    <div class="max-349 mx-auto mb-20 text-center">
                        <img class="mb-20" src="{{ asset('public/assets/admin/img/modal/delete-icon.png') }}" alt="">
                        <h5 class="modal-title mb-3">{{ $title }}</h5>
                        <p>{{ $text }}</p>
                        <div class="btn--container justify-content-center">
                            <button type="button" class="btn btn--reset min-w-120px" data-dismiss="modal">{{ translate('messages.No') }}</button>
                            <button type="button" id="{{ $key }}-confirm" class="btn btn--danger min-w-120px"
                                data-ajax-target="" data-ajax-refresh="[data-ajax-region]" data-ajax-close="#{{ $key }}-modal">{{ translate('messages.Delete') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endforeach
