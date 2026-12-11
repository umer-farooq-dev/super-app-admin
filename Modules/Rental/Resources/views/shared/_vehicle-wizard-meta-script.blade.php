{{--
    Client-side side of VehicleFormInput::metaRules() for the shared meta data card
    (admin-views...partial._meta_data, which other modules use too, so it is adjusted here rather
    than edited): title / description required, the snippet and video-preview values numeric
    (-1 = no limit) and editable only while their box is ticked, the image JPG / PNG / WEBP up to 2 MB.

    @param string $scope  selector of the element around the meta card
    @param bool $required  mark title / description required (false on the vehicle wizard)
--}}
<script>
    "use strict";
    $(function () {
        const $scope = $(@json($scope));
        if (!$scope.length) {
            return;
        }

        @json($required ?? true) && $scope.find('textarea[name="meta_title"], textarea[name="meta_description"]').each(function () {
            $(this).prop('required', true);
            const $label = $(this).closest('.form-group').find('label').first();
            if (!$label.find('.text-danger').length) {
                $label.append('<span class="text-danger">*</span>');
            }
        });

        [['meta_max_snippet', 'meta_max_snippet_value', @json(translate('messages.Max snippet'))],
         ['meta_max_video_preview', 'meta_max_video_preview_value', @json(translate('messages.Max video preview'))]].forEach(function (pair) {
            const $box = $scope.find('input[name="' + pair[0] + '"]');
            const $value = $scope.find('input[name="' + pair[1] + '"]');
            $value.attr({type: 'number', min: -1, step: 1, 'aria-label': pair[2]});
            const sync = function () {
                $value.prop('disabled', !$box.is(':checked')).prop('required', $box.is(':checked'));
            };
            $box.on('change', sync);
            sync();
        });

        // The shared uploader lists every IMAGE_FORMAT (GIF too); the vehicle rule refuses GIF.
        $scope.find('#meta_data_image').closest('.mx-auto').find('p.gray-dark').text(@json(translate('messages.Meta image must be a JPG, PNG or WEBP file of up to 2 MB')));

        $scope.find('input[type="file"][name="meta_image"]').attr('accept', '.jpg,.jpeg,.png,.webp').on('change', function () {
            const file = this.files && this.files[0];
            if (file && (!/\.(jpe?g|png|webp)$/i.test(file.name) || file.size > 2 * 1024 * 1024)) {
                toastr.error(@json(translate('messages.Meta image must be a JPG, PNG or WEBP file of up to 2 MB')));
                this.value = '';
            }
        });
    });
</script>
