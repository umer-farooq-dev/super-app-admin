"use strict";

// Prescription image slider (_image-slider.blade.php). Arrows stop at the first and last image
// rather than wrapping, so it is always clear where the set ends; the thumbnails jump straight
// to one. Delegated, because the admin panel loads the slider by ajax.
function rxShowSlide($slider, index) {
    const $slides = $slider.find('[data-rx-slide]');
    const last = $slides.length - 1;
    const target = Math.max(0, Math.min(last, index));

    $slides.addClass('d-none').eq(target).removeClass('d-none');
    $slider.find('[data-rx-thumb]').removeClass('is-active').filter('[data-rx-thumb="' + target + '"]').addClass('is-active');
    $slider.find('[data-rx-count]').text((target + 1) + ' / ' + $slides.length);
    $slider.find('[data-rx-prev]').prop('disabled', target === 0);
    $slider.find('[data-rx-next]').prop('disabled', target === last);
}

$(document).on('click', '[data-rx-prev], [data-rx-next]', function () {
    const $slider = $(this).closest('[data-rx-slider]');
    const $slides = $slider.find('[data-rx-slide]');
    const current = $slides.index($slides.not('.d-none'));

    rxShowSlide($slider, current + ($(this).is('[data-rx-next]') ? 1 : -1));
});

$(document).on('click', '[data-rx-thumb]', function () {
    rxShowSlide($(this).closest('[data-rx-slider]'), Number($(this).data('rx-thumb')));
});

$(function () {
    const $builder = $('#rx-offer-builder');

    if (!$builder.length) {
        return;
    }

    const label = (key) => $builder.data('label-' + key);
    const state = {available: [], unavailable: []};
    let nextUid = 1;
    let searchTimer = null;

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = text;
        }
        return node;
    };

    const lineKey = (line) => line.item_id + '|' + (line.variant || '');

    const usedKeys = () => {
        const keys = state.available.map(lineKey);
        state.unavailable.forEach((block) => block.alternatives.forEach((alternative) => keys.push(lineKey(alternative))));
        return keys;
    };

    const medicineInfo = (medicine) => {
        const info = el('div', 'flex-grow-1 min-w-0');
        info.appendChild(el('div', 'text-title text-truncate', medicine.name + (medicine.variant ? ' (' + medicine.variant + ')' : '')));
        if (medicine.subtitle) {
            info.appendChild(el('div', 'fs-12 text-muted text-truncate', medicine.subtitle));
        }
        if (medicine.discounted_price_label) {
            const price = el('div', 'fs-12');
            price.append(el('span', 'font-weight-bold', medicine.discounted_price_label), ' ', el('del', 'text-muted', medicine.price_label));
            info.appendChild(price);
        } else if (medicine.price_label) {
            info.appendChild(el('div', 'fs-12 font-weight-bold', medicine.price_label));
        }
        return info;
    };

    const medicineImage = (medicine) => {
        const image = el('img', 'rx-line-img');
        image.src = medicine.image_full_url || '';
        image.alt = '';
        return image;
    };

    const stepper = (line) => {
        const wrapper = el('div', 'rx-stepper');
        const minus = el('button', '', '−');
        const value = el('span', '', line.quantity);
        const plus = el('button', '', '+');

        minus.type = 'button';
        plus.type = 'button';
        minus.addEventListener('click', () => {
            line.quantity = Math.max(1, line.quantity - 1);
            value.textContent = line.quantity;
        });
        plus.addEventListener('click', () => {
            line.quantity = Math.min(line.stock, line.quantity + 1);
            value.textContent = line.quantity;
        });

        wrapper.append(minus, value, plus);
        return wrapper;
    };

    const removeButton = (onRemove) => {
        const button = el('button', 'rx-remove');
        button.type = 'button';
        button.appendChild(el('i', 'tio-delete-outlined'));
        button.addEventListener('click', onRemove);
        return button;
    };

    const lineRow = (line, onRemove) => {
        const row = el('div', 'rx-line-row');
        const controls = el('div', 'rx-line-controls');
        controls.append(stepper(line), removeButton(onRemove));
        row.append(medicineImage(line), medicineInfo(line), controls);
        return row;
    };

    const render = () => {
        const available = document.getElementById('rx-available-list');
        const unavailable = document.getElementById('rx-unavailable-list');

        available.replaceChildren(...state.available.map((line, index) => {
            const card = el('div', 'rx-card mb-2');
            card.appendChild(lineRow(line, () => {
                state.available.splice(index, 1);
                render();
            }));
            return card;
        }));

        unavailable.replaceChildren(...state.unavailable.map((block, index) => {
            const card = el('div', 'rx-card mb-2');
            const header = el('div', 'd-flex align-items-center gap-3');

            if (block.item_id) {
                const info = el('div', 'flex-grow-1 min-w-0');
                info.appendChild(el('div', 'fs-12 text-muted mb-1', label('unavailable')));
                const row = el('div', 'd-flex align-items-center gap-3');
                row.append(medicineImage(block), medicineInfo(block));
                info.appendChild(row);
                header.appendChild(info);
            } else {
                const info = el('div', 'flex-grow-1');
                info.appendChild(el('label', 'fs-12 text-muted mb-1', label('type-name')));
                const input = el('input', 'form-control');
                input.type = 'text';
                input.maxLength = 191;
                input.value = block.name;
                input.placeholder = label('type-name');
                input.addEventListener('input', () => {
                    block.name = input.value;
                });
                const inputRow = el('div', 'd-flex align-items-center gap-3');
                inputRow.append(input, removeButton(() => {
                    state.unavailable.splice(index, 1);
                    render();
                }));
                info.appendChild(inputRow);
                header.appendChild(info);
            }

            if (block.item_id) {
                header.appendChild(removeButton(() => {
                    state.unavailable.splice(index, 1);
                    render();
                }));
            }

            card.appendChild(header);

            if (block.alternatives.length) {
                card.appendChild(el('div', 'fs-12 text-muted mt-3 mb-1', label('alternatives')));
            }

            block.alternatives.forEach((alternative, alternativeIndex) => {
                const holder = el('div', 'mb-2');
                holder.appendChild(lineRow(alternative, () => {
                    block.alternatives.splice(alternativeIndex, 1);
                    render();
                }));
                card.appendChild(holder);
            });

            const picker = el('div', 'rx-picker mt-2');
            picker.dataset.picker = 'alternative';
            picker.dataset.block = block.uid;
            // A button, not an <a href="javascript:">: that href showed in the browser's status bar
            // and, dragged a little on click, was dropped into the search box as text.
            const link = el('button', 'btn btn-link p-0 d-block w-100 text-center fs-12 rx-alternative-toggle', '+ ' + label('add-alternative'));
            link.type = 'button';
            const input = el('input', 'form-control rx-picker-input d-none');
            input.type = 'search';
            input.autocomplete = 'off';
            picker.append(link, input, el('div', 'rx-picker-results d-none'));
            card.appendChild(picker);

            return card;
        }));
    };

    const resultRow = (medicine, disabled) => {
        const row = el('div', 'rx-result' + (disabled ? ' is-disabled' : ''));
        const stock = el('div', 'text-right fs-12');
        stock.append(el('div', 'text-muted', label('stock')), el('div', 'font-weight-bold', medicine.stock));
        row.append(medicineImage(medicine), medicineInfo(medicine), stock);
        row.dataset.medicine = JSON.stringify(medicine);
        return row;
    };

    const placeResults = (picker, results) => {
        const gap = 12;
        const rect = picker.getBoundingClientRect();
        const below = window.innerHeight - rect.bottom - gap;
        const above = rect.top - gap;

        results.style.maxHeight = '';
        const up = below < Math.min(results.scrollHeight, 340) && above > below;

        results.classList.toggle('rx-picker-results--up', up);
        results.style.maxHeight = Math.min(340, Math.max(up ? above : below, 120)) + 'px';
    };

    const showResults = ($picker, data) => {
        const results = $picker.find('.rx-picker-results')[0];
        const isAlternative = $picker.data('picker') === 'alternative';
        const nodes = [];

        if (data.alternatives.length) {
            nodes.push(el('div', 'rx-result-group', label('alternatives')));
            data.alternatives.forEach((medicine) => nodes.push(resultRow(medicine, isAlternative && medicine.stock < 1)));
        }

        if (data.others.length) {
            if (data.alternatives.length) {
                nodes.push(el('div', 'rx-result-group', label('others')));
            }
            data.others.forEach((medicine) => nodes.push(resultRow(medicine, isAlternative && medicine.stock < 1)));
        }

        if (!nodes.length) {
            nodes.push(el('div', 'text-muted text-center p-2', label('no-result')));
        }

        results.replaceChildren(...nodes);
        results.classList.remove('d-none');
        placeResults($picker[0], results);
    };

    const blockFor = ($picker) => state.unavailable.find((block) => String(block.uid) === String($picker.data('block')));

    const search = ($picker) => {
        const block = blockFor($picker);
        $.get($builder.data('medicines-url'), {
            search: $picker.find('.rx-picker-input').val(),
            for_item_id: block && block.item_id ? block.item_id : '',
        }).done((data) => showResults($picker, data));
    };

    $builder.on('focus input', '.rx-picker-input', function () {
        const $picker = $(this).closest('.rx-picker');
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => search($picker), 300);
    });

    $builder.on('click', '.rx-alternative-toggle', function () {
        const $picker = $(this).closest('.rx-picker');
        $(this).addClass('d-none');
        $picker.find('.rx-picker-input').removeClass('d-none').trigger('focus');
    });

    $builder.on('click', '.rx-result', function () {
        if ($(this).hasClass('is-disabled')) {
            return;
        }

        const medicine = $(this).data('medicine');
        const $picker = $(this).closest('.rx-picker');
        const line = Object.assign({}, medicine, {quantity: 1});

        if (usedKeys().includes(lineKey(line))) {
            toastr.warning(label('duplicate'));
            return;
        }

        if ($picker.data('picker') === 'alternative') {
            blockFor($picker).alternatives.push(line);
        } else if (medicine.stock > 0) {
            state.available.push(line);
        } else if (!state.unavailable.some((block) => lineKey(block) === lineKey(medicine))) {
            state.unavailable.push(Object.assign({uid: nextUid++, alternatives: []}, medicine));
        } else {
            toastr.warning(label('duplicate'));
            return;
        }

        $picker.find('.rx-picker-input').val('');
        $picker.find('.rx-picker-results').addClass('d-none');
        render();
    });

    $(window).on('scroll resize', function () {
        $builder.find('.rx-picker-results:not(.d-none)').each(function () {
            placeResults($(this).closest('.rx-picker')[0], this);
        });
    });

    $(document).on('click', function (event) {
        if (!$(event.target).closest('.rx-picker').length) {
            $builder.find('.rx-picker-results').addClass('d-none');
        }
    });

    $('#rx-add-unavailable').on('click', function () {
        state.unavailable.push({uid: nextUid++, item_id: null, name: '', alternatives: []});
        render();
    });

    $('#rx-submit-offer').on('click', function () {
        const payload = {
            available: state.available.map((line) => ({item_id: line.item_id, variant: line.variant, quantity: line.quantity})),
            unavailable: state.unavailable.map((block) => ({
                item_id: block.item_id,
                // The picked variant, so the offer records which one and prices it right.
                variant: block.item_id ? (block.variant || null) : null,
                name: block.item_id ? null : block.name,
                alternatives: block.alternatives.map((line) => ({item_id: line.item_id, variant: line.variant, quantity: line.quantity})),
            })),
        };

        if (!payload.available.length && !payload.unavailable.some((block) => block.alternatives.length)) {
            toastr.error(label('empty'));
            return;
        }

        const $button = $(this).prop('disabled', true);

        $.ajax({
            url: $builder.data('submit-url'),
            method: 'POST',
            data: JSON.stringify(payload),
            contentType: 'application/json',
            headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json'},
        }).done((response) => {
            window.location.href = response.redirect;
        }).fail((xhr) => {
            toastr.error(xhr.responseJSON?.message || xhr.statusText);
            $button.prop('disabled', false);
        });
    });

    render();
});

$(document).on('click', '.rx-offcanvas-open', function () {
    $.get($(this).data('url')).done(function (data) {
        $('#rx-offcanvas-body').html(data.view);
        $('#rx-offcanvas-body select.js-select2-custom').each(function () {
            $.HSCore.components.HSSelect2.init($(this));
        });
        $('#rx-offcanvas-body [data-toggle="tooltip"]').tooltip();
        $('#rx-offcanvas').addClass('open');
        $('#offcanvasOverlay').addClass('show');
        $('body').addClass('modal-open');
    });
});

$(document).on('click', '.rx-offcanvas-close, #offcanvasOverlay', function () {
    $('#rx-offcanvas').removeClass('open');
    $('#offcanvasOverlay').removeClass('show');
    $('body').removeClass('modal-open');
});

$(document).on('click', '#rx-offcanvas [data-rx-pane-open]', function () {
    const pane = $(this).data('rx-pane-open');

    $('#rx-offcanvas [data-rx-pane]').addClass('d-none').filter('[data-rx-pane="' + pane + '"]').removeClass('d-none');
    $('#rx-offcanvas-body').scrollTop(0);
});

$(document).on('reset', '#rx-assign-form', function () {
    setTimeout(() => $(this).find('select.js-select2-custom').val('').trigger('change'));
});
