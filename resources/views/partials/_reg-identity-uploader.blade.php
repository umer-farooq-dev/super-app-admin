{{--
    Identity image uploader for the public sign-up forms (delivery man, rider): up to five images
    through the spartan picker, sent as identity_image[]. Each empty tile shows the same
    placeholder as the photo uploader (icon, "Drop here", the format note) -- the picker's stock
    image is hidden by landing.css (.reg-identity-uploader). Include it inside @push('script_2');
    the page holds <div class="row reg-identity-uploader" id="coba"></div> where the tiles go.
--}}
<template id="regIdentityPlaceholder">
    <div class="upload-placeholder">
        <div class="upload-icon">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
        </div>
        <p><strong>{{ translate('Drop here') }}</strong></p>
        <div class="upload-note">{{ translate('Drag & drop or click to upload') }} &middot; JPG, PNG ({{ translate('Max') }} 2MB)</div>
    </div>
</template>

<script src="{{ asset('public/assets/admin/js/spartan-multi-image-picker.js') }}"></script>
<script type="text/javascript">
    "use strict";
    $(function () {
        var placeholder = document.getElementById('regIdentityPlaceholder');

        // The picker adds a tile at start and after every pick; give each new one the placeholder.
        function decorateTiles() {
            $('#coba .file_upload').each(function () {
                if (!$(this).children('.upload-placeholder').length) {
                    $(this).find('.spartan_image_placeholder').after(placeholder.content.cloneNode(true));
                }
            });
        }

        $("#coba").spartanMultiImagePicker({
            fieldName: 'identity_image[]',
            maxCount: 5,
            rowHeight: '140px',
            groupClassName: 'col-lg-2 col-md-4 col-sm-4 col-6',
            maxFileSize: '{{ MAX_FILE_SIZE * 1024 * 1024 }}',
            placeholderImage: {
                image: '{{ asset('public/assets/admin/img/upload-img.png') }}',
                width: '100%',
            },
            dropFileLabel: "{{ translate('Drop here') }}",
            onAddRow: decorateTiles,
            onExtensionErr: function () {
                toastr.error('{{ translate('Please upload a file in a supported format') . ': PNG, JPG' }}', {
                    CloseButton: true,
                    ProgressBar: true
                });
            },
            onSizeErr: function () {
                toastr.error('{{ translate('messages.File size too big') }}', {
                    CloseButton: true,
                    ProgressBar: true
                });
            }
        });

        decorateTiles();
    });
</script>
