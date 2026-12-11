"use strict";

$(function () {
    function pharmacyAjaxSelect($select, url, extraParams) {
        $select.select2({
            ajax: {
                url: url,
                data: function (params) {
                    return Object.assign({q: params.term, page: params.page}, extraParams ? extraParams() : {});
                },
                processResults: function (data) {
                    return {results: data};
                }
            }
        });
    }

    const $pharmacyItemForm = $('#pharmacy-item-form');
    const categoriesUrl = $pharmacyItemForm.data('categories-url');
    const moduleId = $pharmacyItemForm.data('module-id');

    pharmacyAjaxSelect($('#category_id'), categoriesUrl, function () {
        return {parent_id: 0, module_id: moduleId};
    });

    pharmacyAjaxSelect($('#sub-categories'), categoriesUrl, function () {
        return {parent_id: $('#category_id').val() || -1, module_id: moduleId, sub_category: 1};
    });

    pharmacyAjaxSelect($('#condition_id'), $pharmacyItemForm.data('conditions-url'));

    function syncVariantStock() {
        const $stock = $('#current_stock');
        const $variantStocks = $('#variant_combination input[name^="stock_"]');

        if (!$stock.length) {
            return;
        }

        if (!$variantStocks.length) {
            $stock.prop('readonly', false);
            return;
        }

        let total = 0;

        $variantStocks.each(function () {
            total += parseInt($(this).val() || 0, 10);
        });

        $stock.prop('readonly', true).val(total);
    }

    window.combination_update = function () {
        $.post($pharmacyItemForm.data('combination-url'), $pharmacyItemForm.serialize() + '&stock=' + $pharmacyItemForm.data('variant-stock'))
            .done(function (data) {
                $('#variant_combination').html(data.view);
                syncVariantStock();
            });
    };

    $(document).on('input', '#variant_combination input[name^="stock_"]', syncVariantStock);
    syncVariantStock();

    function addChoiceOption(id, title) {
        const $item = $('<div class="__choos-item"></div>');
        const $head = $('<div></div>');

        $head.append($('<input>', {type: 'hidden', name: 'choice_no[]', value: id}));
        $head.append($('<input>', {type: 'text', class: 'form-control d-none', name: 'choice[]', value: title, readonly: true}));
        $head.append($('<label class="form-label"></label>').text(title));

        $item.append($head);
        $item.append($('<div></div>').append($('<input>', {
            type: 'text',
            class: 'form-control combination_update',
            name: 'choice_options_' + id + '[]',
            placeholder: $('#message-enter-choice-values').data('text'),
            'data-role': 'tagsinput'
        })));

        $('#customer_choice_options').append($item);
        $item.find('input[data-role=tagsinput]').tagsinput();
    }

    $('#choice_attributes').on('change', function () {
        $('#customer_choice_options').html(null);
        window.combination_update();

        $(this).find('option:selected').each(function () {
            addChoiceOption($(this).val(), $(this).text().trim());
        });
    });

    $(document).on('change', '.combination_update, .call-update-sku', function () {
        window.combination_update();
    });

    $('#unit_price').on('keyup', function () {
        if ($('#customer_choice_options input[name="choice_no[]"]').length) {
            window.combination_update();
        }
    });

    $('#category_id').on('change', function () {
        $('#sub-categories').val(null).trigger('change');
    });

    document.querySelectorAll('.pharmacy-rich-editor').forEach(function (textarea) {
        CKEDITOR.replace(textarea.id, {
            extraPlugins: 'colorbutton,justify',
            removePlugins: 'elementspath',
            resize_enabled: false,
            height: 240,
            toolbar: [
                ['Bold', 'Italic', 'Underline', 'TextColor'],
                ['NumberedList', 'BulletedList', 'Outdent', 'Indent'],
                ['JustifyLeft', 'JustifyCenter', 'JustifyRight'],
                ['Link', 'Unlink', 'RemoveFormat'],
                ['Maximize']
            ]
        });
    });

    // The text a reader sees: tags stripped, entities decoded, runs of whitespace as one space --
    // the same count PharmacyItemRequest::visibleLength() validates.
    function visibleLength(html) {
        const holder = document.createElement('div');
        holder.innerHTML = html || '';
        return (holder.textContent || '').replace(/\s+/g, ' ').trim().length;
    }

    function updateLongDescriptionCount(editor) {
        const max = parseInt($('#' + editor.name).data('max-chars'), 10);
        const length = visibleLength(editor.getData());
        $('.long-description-count[data-for="' + editor.name + '"]').text(length)
            .closest('div').toggleClass('text-danger', max > 0 && length > max).toggleClass('text-muted', !(max > 0 && length > max));
        return { length: length, max: max };
    }

    // Keys that add no visible character: backspace, tab, enter (a line break counts as whitespace),
    // page up/down, end/home, the arrows, delete.
    const NON_TYPING_KEYS = [8, 9, 13, 33, 34, 35, 36, 37, 38, 39, 40, 46];

    CKEDITOR.on('instanceReady', function (event) {
        const editor = event.editor;
        const limited = $('#' + editor.name).data('max-chars') > 0;

        editor.on('change', function () {
            editor.updateElement();
            if (limited) updateLongDescriptionCount(editor);
        });

        if (!limited) return;
        updateLongDescriptionCount(editor);

        // Stop typing at the limit. Shortcuts (Ctrl/Cmd + key) and editing keys still work.
        // CKEditor packs modifiers into keyCode's high bits; the low 16 bits are the key itself.
        // Shift is not a shortcut (Shift + letter types a capital), so only Ctrl/Cmd and Alt pass.
        editor.on('key', function (keyEvent) {
            const code = keyEvent.data.keyCode;
            const isShortcut = (code & (CKEDITOR.CTRL | CKEDITOR.ALT)) !== 0;
            const count = updateLongDescriptionCount(editor);
            if (count.length >= count.max && !isShortcut && NON_TYPING_KEYS.indexOf(code & 0xFFFF) === -1) {
                keyEvent.cancel();
            }
        });

        // Refuse a paste that would go over the limit, rather than cutting it off mid-sentence.
        editor.on('paste', function (pasteEvent) {
            const count = updateLongDescriptionCount(editor);
            if (count.length + visibleLength(pasteEvent.data.dataValue) > count.max) {
                pasteEvent.cancel();
                toastr.error($('.long-description-count[data-for="' + editor.name + '"]').data('limit-message'));
            }
        });
    });

    function updateShortDescriptionCount(textarea) {
        $(textarea).closest('.form-group').find('.short-description-count').text(textarea.value.length);
    }

    $('.short-description-input').each(function () {
        updateShortDescriptionCount(this);
    }).on('input change', function () {
        updateShortDescriptionCount(this);
    });

    $pharmacyItemForm.on('reset', function () {
        setTimeout(function () {
            $('.pharmacy-rich-editor').each(function () {
                const editor = CKEDITOR.instances[this.id];
                editor?.setData(this.value, function () {
                    updateLongDescriptionCount(editor);
                });
            });
            $('.short-description-input').each(function () {
                updateShortDescriptionCount(this);
            });
        }, 0);
    });

    $(document).on('click', '.existing-item-image__remove', function () {
        $pharmacyItemForm.append($('<input>', {type: 'hidden', name: 'removed_images[]', value: $(this).data('img')}));
        $(this).closest('.existing-item-image').remove();
    });

    const $alternativeDrawer = $('#alternative-drawer');
    const $alternativeDrawerList = $('#alternative-drawer-list');
    const $alternativeFormList = $('#alternative-selected-list');
    const $alternativeSearch = $('#alternative-search');
    const $alternativeResults = $('#alternative-search-results');
    let alternativeSearchTimer = null;
    const initialAlternativeFormHtml = $alternativeFormList.html();

    $pharmacyItemForm.on('reset', function () {
        $alternativeFormList.html(initialAlternativeFormHtml);
        renumberAlternatives($alternativeFormList);
    });

    function renumberAlternatives($list) {
        $list.find('.alternative-card__index').each(function (index) {
            $(this).text((index + 1) + '.');
        });

        if ($list.is($alternativeDrawerList)) {
            $list.find('.alternative-card').removeClass('col-md-6 col-xl-4').addClass('col-12');
            $('#alternative-drawer-list-section').toggleClass('d-none', !$list.children().length);
        } else {
            $list.find('.alternative-card').removeClass('col-12').addClass('col-md-6 col-xl-4');
        }
    }

    function drawerAlternativeIds() {
        return $alternativeDrawerList.find('.alternative-card').map(function () {
            return String($(this).data('id'));
        }).get();
    }

    function markAlternativeResults() {
        const ids = drawerAlternativeIds();

        $alternativeResults.find('.alternative-result').each(function () {
            $(this).find('.alternative-result__check').toggleClass('d-none', !ids.includes(String($(this).data('id'))));
        });
    }

    function toggleAlternativeDrawer(open) {
        $alternativeDrawer.toggleClass('open', open);
        $('#offcanvasOverlay').toggleClass('show', open);
        $('body').toggleClass('modal-open', open);
    }

    $('#alternative-drawer-open').on('click', function () {
        $alternativeDrawerList.html($alternativeFormList.html());
        renumberAlternatives($alternativeDrawerList);
        $alternativeSearch.val('');
        $alternativeResults.addClass('d-none').empty();
        toggleAlternativeDrawer(true);
    });

    $(document).on('click', '.alternative-drawer-close, #offcanvasOverlay', function () {
        toggleAlternativeDrawer(false);
    });

    $alternativeSearch.on('input', function () {
        const term = $(this).val().trim();

        clearTimeout(alternativeSearchTimer);

        if (!term) {
            $alternativeResults.addClass('d-none').empty();
            return;
        }

        alternativeSearchTimer = setTimeout(function () {
            $.get($alternativeSearch.data('url'), {search: term, except_id: $alternativeSearch.data('except-id')})
                .done(function (data) {
                    $alternativeResults.html(data.view).removeClass('d-none');
                    markAlternativeResults();
                });
        }, 300);
    });

    $(document).on('click', '.alternative-result', function () {
        const id = String($(this).data('id'));

        if (drawerAlternativeIds().includes(id)) {
            $alternativeDrawerList.find('.alternative-card[data-id="' + id + '"]').remove();
        } else {
            $alternativeDrawerList.append($(this).find('template.alternative-result__card').html());
        }

        renumberAlternatives($alternativeDrawerList);
        $alternativeSearch.val('');
        $alternativeResults.addClass('d-none').empty();
    });

    $(document).on('click', '.alternative-card__remove', function () {
        const $list = $(this).closest('#alternative-drawer-list, #alternative-selected-list');

        $(this).closest('.alternative-card').remove();
        renumberAlternatives($list);
        markAlternativeResults();
    });

    $(document).on('click', function (event) {
        if (!$(event.target).closest('#alternative-search, #alternative-search-results').length) {
            $alternativeResults.addClass('d-none');
        }
    });

    $alternativeSearch.on('focus', function () {
        if ($alternativeResults.children().length) {
            $alternativeResults.removeClass('d-none');
        }
    });

    $('#alternative-drawer-reset, #alternative-drawer-clear').on('click', function () {
        $alternativeDrawerList.empty();
        renumberAlternatives($alternativeDrawerList);
        markAlternativeResults();
    });

    $('#alternative-drawer-add').on('click', function () {
        $alternativeFormList.html($alternativeDrawerList.html());
        renumberAlternatives($alternativeFormList);
        toggleAlternativeDrawer(false);
    });

    renumberAlternatives($alternativeFormList);
});
