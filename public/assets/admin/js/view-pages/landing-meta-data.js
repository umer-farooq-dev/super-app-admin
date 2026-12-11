"use strict";

$(function () {
    const $form = $('#landing-meta-form');
    if (!$form.length) {
        return;
    }

    const $title = $('#meta_title');
    const $description = $('#meta_description');
    const $imageInput = $('#meta_data_image');
    const $uploader = $imageInput.closest('.upload-file_custom');
    const $uploaderImage = $uploader.find('.upload-file-img');
    const $deleteFlag = $uploader.find('.image-delete-flag');
    const $previewImage = $('#lmd_preview_image');
    const $previewEmpty = $('#lmd_preview_image_empty');
    const savedImage = $previewImage.attr('src') || '';
    const lengthLabels = {
        short: $form.data('label-short'),
        good: $form.data('label-good'),
        long: $form.data('label-long'),
    };
    const directiveNames = ['meta_no_follow', 'meta_no_image_index', 'meta_no_archive', 'meta_no_snippet'];

    if (savedImage) {
        $uploaderImage.attr('data-default-src', savedImage);
    }

    function lengthState(length, min, max) {
        if (!length) {
            return null;
        }
        if (length < min) {
            return 'short';
        }
        return length > max ? 'long' : 'good';
    }

    function renderLength($field) {
        const state = lengthState($field.val().trim().length, Number($field.data('recommended-min')), Number($field.data('recommended-max')));
        $('[data-length-for="' + $field.attr('id') + '"]')
            .toggleClass('d-none', !state)
            .toggleClass('tps-pill--on', state === 'good')
            .toggleClass('tps-pill--warn', state === 'short' || state === 'long')
            .text(state ? lengthLabels[state] : '');
    }

    function renderText() {
        const title = $title.val().trim();
        const description = $description.val().trim();

        $('[data-preview="title"]').text(title || $form.data('fallback-title'));
        $('[data-preview="description"]')
            .text(description || $form.data('fallback-description'))
            .toggleClass('is-placeholder', !description);

        renderLength($title);
        renderLength($description);
    }

    function renderImage(src) {
        if (src) {
            $previewImage.attr('src', src).prop('hidden', false);
            $previewEmpty.prop('hidden', true);
        } else {
            $previewImage.removeAttr('src').prop('hidden', true);
            $previewEmpty.prop('hidden', false);
        }
    }

    function limitValue(name) {
        const $toggle = $('input[name="' + name + '"]');
        const value = String($('[name="' + name + '_value"]').val() ?? '').trim();
        return $toggle.is(':checked') && value !== '' ? value : null;
    }

    function renderRobots() {
        const parts = [$('input[name="meta_index"]:checked').val() === '0' ? 'noindex' : 'index'];
        parts.push($('input[name="meta_no_follow"]').is(':checked') ? 'nofollow' : 'follow');

        directiveNames.slice(1).forEach(function (name) {
            const $checkbox = $('input[name="' + name + '"]');
            if ($checkbox.is(':checked')) {
                parts.push($checkbox.val());
            }
        });

        const limits = {
            meta_max_snippet: 'max-snippet',
            meta_max_video_preview: 'max-video-preview',
            meta_max_image_preview: 'max-image-preview',
        };
        Object.keys(limits).forEach(function (name) {
            const value = limitValue(name);
            if (value !== null) {
                parts.push(limits[name] + ':' + value);
            }
        });

        $('#lmd_robots_directive').text('<meta name="robots" content="' + parts.join(', ') + '">');
    }

    function syncLimit($toggle) {
        const isOn = $toggle.is(':checked');
        $($toggle.data('limit-body'))
            .prop('hidden', !isOn)
            .find('input, select')
            .prop('disabled', !isOn);
    }

    function renderAll() {
        renderText();
        $('[data-limit-body]').each(function () {
            syncLimit($(this));
        });
        renderRobots();
    }

    $title.add($description).on('input', renderText);

    $('input[name="meta_index"]').on('change', function () {
        const isNoIndex = $(this).val() === '0';
        directiveNames.forEach(function (name) {
            $('input[name="' + name + '"]').prop('checked', isNoIndex);
        });
        renderRobots();
    });

    $('[data-limit-body]').on('change', function () {
        syncLimit($(this));
        renderRobots();
    });

    $form.on('change input', 'input[name^="meta_no_"], [name$="_value"]', renderRobots);

    $imageInput.on('change', function () {
        $deleteFlag.val('0');
        const file = this.files && this.files[0];
        if (!file) {
            return;
        }
        const reader = new FileReader();
        reader.onload = function (event) {
            renderImage(event.target.result);
        };
        reader.readAsDataURL(file);
    });

    $uploader.find('.remove_btn').on('click', function () {
        $deleteFlag.val('1');
        renderImage('');
    });

    $form.on('reset', function () {
        $deleteFlag.val('0');
        setTimeout(function () {
            renderImage(savedImage);
            renderAll();
        });
    });

    renderAll();
});
