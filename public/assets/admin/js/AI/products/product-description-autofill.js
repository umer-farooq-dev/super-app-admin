
$(document).on('click', '.auto_fill_description', function () {
    const $button = $(this);
    const lang = $button.data('lang');
    const route = $button.data('route');
    const type = $button.data('type');
    const target = $button.data('target');

    const $editorContainer = $('#editor-container-' + lang);
    const $editor = $('#description-' + lang + '-editor');
    const description = $('#description-' + lang);
    const requestType = $('#request_type').val();
    const store_id = $('#store_id').val();
    const module_type = $('#module_type').val();

 let $input = (type === 'default')
        ? $('#default_name')
        : $('#' + lang + '_name');

    let name = $input.val();

    if (!name) {
        if($('#default_name').val()){
            name = $('#default_name').val();
        } else
        {
            toastr.error($button.data('error'));
            return;
        }
    }



    $editorContainer.addClass('animating');
    $button.prop('disabled', true);
    $button.find('.btn-text').text('');
    const $aiText = $button.find('.ai-text-animation');
    $aiText.removeClass('d-none').addClass('ai-text-animation-visible');
    let $wrapper = $(this).closest('.des_wrapper').find('.outline-wrapper');
    $wrapper.addClass('outline-animating');

    $.ajax({
        url: route,
        type: 'GET',
        dataType: 'json',
        data: {
            name: name,
            langCode: lang,
            requestType: requestType,
            module_type: module_type,
            store_id:store_id,
            length: $button.data('length')
        },
        success: function (response) {
            let $targetInput;
            if (target) {
                $targetInput = $(target);
                $targetInput.val(response.data.description);
            } else if(type === 'default'){
                $targetInput = $('#description-default');
                $targetInput.val(response.data.description);
            }else{
                $targetInput = description;
                $targetInput.val(response.data.description);
            }

            if (window.CKEDITOR && CKEDITOR.instances[$targetInput.attr('id')]) {
                CKEDITOR.instances[$targetInput.attr('id')].setData($targetInput.val());
            }
            $targetInput.trigger('input');

            // Trigger validation to clear required errors
            // FormValidation, not .validate(): calling .validate() creates a jQuery Validate
            // instance, which then adds its own second "This field is required." on submit.
            if ($targetInput.length && window.FormValidation) {
                FormValidation.validateInput($targetInput[0]);
            }

            replaceSVGs();
        },
        error: function (xhr, status, error) {
            console.error('Error:', error);
            if (xhr.responseJSON && xhr.responseJSON.message) {
                toastr.error(xhr.responseJSON.message);
            } else {
                toastr.error('An unexpected error occurred.');
            }
        },

        complete: function () {
            setTimeout(function () {
                $editorContainer.removeClass('animating');
                $wrapper.removeClass('outline-animating');
            }, 500);

            $button.prop('disabled', false);
            $button.find('.btn-text').text('Re-generate');
            $aiText.addClass('d-none').removeClass('ai-text-animation-visible');
        }
    });
});
