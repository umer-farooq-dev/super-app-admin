<div class="modal fade" id="review-reply-modal" tabindex="-1" role="dialog" aria-labelledby="review-reply-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered rvw-reply-dialog" role="document">
        <div class="modal-content rvw-reply">
            <form method="post" data-ajax-form data-ajax-close="#review-reply-modal" data-ajax-refresh="{{ $refresh }}">
                @csrf
                <div class="modal-header rvw-reply__head">
                    <div class="rvw-reply__heading">
                        <h2 class="rvw-reply__title" id="review-reply-title">
                            <span data-reply-mode="new">{{ translate('Reply to review') }}</span>
                            <span data-reply-mode="edit" hidden>{{ translate('Edit reply') }}</span>
                        </h2>
                        <p class="rvw-reply__desc">
                            <span class="rvw-id" data-reply-field="review-id"></span>
                            <span data-reply-field="date"></span>
                        </p>
                    </div>
                    <button type="button" class="close rvw-reply__close" data-dismiss="modal" aria-label="{{ translate('messages.Close') }}">
                        <span class="tio-clear" aria-hidden="true"></span>
                    </button>
                </div>
                <div class="modal-body rvw-reply__body">
                    <section class="rvw-reply__review">
                        <div class="rvw-reply__item">
                            <img class="rvw-reply__thumb onerror-image" data-reply-field="item-image" alt=""
                                 data-onerror-image="{{ asset('public/assets/admin/img/160x160/img1.jpg') }}">
                            <div class="rvw-reply__item-body">
                                <span class="rvw-reply__item-name" data-reply-field="item-name"></span>
                                <span class="rvw-meta" data-reply-order>
                                    <i class="tio-receipt-outlined"></i> {{ translate('messages.Order ID') }}: <span data-reply-field="order-id"></span>
                                </span>
                            </div>
                            <div class="rvw-reply__score">
                                <span class="rvw-stars" data-reply-stars aria-hidden="true"></span>
                                <span class="rvw-rating__value" data-reply-field="rating"></span>
                            </div>
                        </div>
                        <div class="rvw-reply__author">
                            <i class="tio-user-outlined"></i> <span data-reply-field="customer"></span>
                        </div>
                        <p class="rvw-reply__comment" data-reply-field="comment"></p>
                        <p class="rvw-muted mb-0" data-reply-no-comment hidden>{{ translate('messages.No comment left') }}</p>
                        <div class="rvw-reply__attachments" data-reply-attachments data-alt="{{ translate('messages.Review attachment') }}" hidden></div>
                    </section>
                    <div class="rvw-reply__field">
                        <label class="rvw-reply__label" for="review-reply-text">
                            <span>{{ translate('messages.Your reply') }}</span>
                            <span class="rvw-meta" data-reply-replied hidden>{{ translate('messages.Replied') }} <span data-reply-field="replied-at"></span></span>
                        </label>
                        <textarea id="review-reply-text" name="reply" class="form-control" rows="5" maxlength="65000" required
                                  placeholder="{{ translate('messages.Write your reply here') }}"></textarea>
                    </div>
                </div>
                <div class="modal-footer rvw-reply__foot">
                    <button type="button" class="btn btn--reset" data-dismiss="modal"><i class="tio-clear-circle-outlined"></i> {{ translate('messages.Cancel') }}</button>
                    <button type="submit" class="btn btn--primary" data-reply-mode="new"><i class="tio-send"></i> {{ translate('messages.Send reply') }}</button>
                    <button type="submit" class="btn btn--primary" data-reply-mode="edit" hidden><i class="tio-save"></i> {{ translate('messages.Update reply') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('script_2')
    <script>
        "use strict";

        $(document).on('click', '.rvw-reply-open', function () {
            const $trigger = $(this);
            const $modal = $('#review-reply-modal');
            const $form = $modal.find('form');
            const field = name => $modal.find('[data-reply-field="' + name + '"]');
            const reply = $trigger.attr('data-reply') || '';
            const comment = $trigger.attr('data-comment') || '';
            const orderId = $trigger.attr('data-order-id') || '';
            const repliedAt = $trigger.attr('data-replied-at') || '';
            const rating = parseInt($trigger.attr('data-rating'), 10) || 0;
            let attachments = [];

            try {
                attachments = JSON.parse($trigger.attr('data-attachments') || '[]');
            } catch (error) {
                attachments = [];
            }

            $form.attr('action', $trigger.attr('data-action'));
            $form.find('.form-validation-error').remove();
            $form.find('.is-invalid').removeClass('is-invalid');

            $modal.find('[data-reply-mode="new"]').prop('hidden', reply !== '');
            $modal.find('[data-reply-mode="edit"]').prop('hidden', reply === '');

            field('review-id').text($trigger.attr('data-review-id'));
            field('date').text($trigger.attr('data-date'));
            field('item-name').text($trigger.attr('data-item-name'));
            field('item-image').attr({src: $trigger.attr('data-item-image'), alt: $trigger.attr('data-item-name')});
            field('order-id').text(orderId);
            $modal.find('[data-reply-order]').prop('hidden', orderId === '');
            field('customer').text($trigger.attr('data-customer'));
            field('rating').text(rating);
            field('comment').text(comment).prop('hidden', comment === '');
            $modal.find('[data-reply-no-comment]').prop('hidden', comment !== '');

            const $stars = $modal.find('[data-reply-stars]').empty();
            for (let star = 1; star <= 5; star++) {
                $stars.append($('<i>', {class: star <= rating ? 'tio-star' : 'tio-star-outlined'}));
            }

            const $attachments = $modal.find('[data-reply-attachments]').empty().prop('hidden', attachments.length === 0);
            $.each(attachments, function (index, url) {
                $('<a>', {href: url, target: '_blank', rel: 'noopener'})
                    .append($('<img>', {src: url, alt: $attachments.attr('data-alt')}))
                    .appendTo($attachments);
            });

            field('replied-at').text(repliedAt);
            $modal.find('[data-reply-replied]').prop('hidden', repliedAt === '');
            $('#review-reply-text').val(reply);
        });

        $('#review-reply-modal').on('shown.bs.modal', function () {
            $('#review-reply-text').trigger('focus');
        });
    </script>
@endpush
