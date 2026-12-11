"use strict";

$(document).on('click', '.pharmacy-item-delete-btn', function () {
    $('#pharmacy-item-delete-confirm').attr('data-ajax-target', '#' + $(this).data('id'));
    $('#pharmacy-item-delete-modal').modal('show');
});

$(document).on('click', '.pharmacy-item-deny-btn', function () {
    $('#pharmacy-item-deny-id').val($(this).data('id'));
    $('#pharmacy-item-deny-modal').modal('show');
});

$(document).on('click', '.pharmacy-stock-edit-btn', function () {
    $.get($(this).data('url')).done(function (data) {
        $('#pharmacy-stock-modal-content').html(data.view);
        $('#pharmacy-stock-modal').modal('show');
    });
});

$(function () {
    const $storeFilter = $('.pharmacy-store-filter');

    if (!$storeFilter.length) {
        return;
    }

    $storeFilter.select2({
        ajax: {
            url: $storeFilter.data('stores-url'),
            data: function (params) {
                return {
                    q: params.term,
                    all: true,
                    module_id: $storeFilter.data('module-id'),
                    zone_ids: $storeFilter.data('zone-id') ? [$storeFilter.data('zone-id')] : undefined,
                    page: params.page
                };
            },
            processResults: function (data) {
                return {results: data};
            }
        }
    });
});

$(document).on('click', '.pharmacy-store-item-delete-btn', function () {
    $('#pharmacy-store-item-delete-confirm').attr('data-ajax-target', '#' + $(this).data('id'));
    $('#pharmacy-store-item-delete-modal').modal('show');
});

// See More only when the clamped description actually runs past its five lines; a short one
// showed the button anyway. A hidden language tab measures 0, so each tab is measured again
// when it is opened, and every one again on resize. An expanded description is left alone,
// so its See Less stays put.
function syncDescriptionToggles() {
    document.querySelectorAll('.idt-hero__desc-toggle[data-more]').forEach(function (toggle) {
        const desc = toggle.previousElementSibling;

        if (!desc || desc.offsetParent === null || !desc.classList.contains('idt-hero__desc--clamped')) {
            return;
        }

        toggle.classList.toggle('is-visible', desc.scrollHeight > desc.clientHeight + 1);
    });
}

$(syncDescriptionToggles);
$(window).on('load resize', syncDescriptionToggles);
$(document).on('click', '.lang_link', function () {
    setTimeout(syncDescriptionToggles, 0);
});

$(document).on('click', '.idt-hero__desc-toggle[data-more]', function () {
    const desc = this.previousElementSibling;
    const clamped = desc.classList.toggle('idt-hero__desc--clamped');

    this.textContent = clamped ? $(this).data('more') : $(this).data('less');
});

// Alternative medicine carousel. Each arrow moves exactly one card (the track snaps to card
// edges) and stops at its end instead of wrapping round; an arrow with nowhere to go is hidden.
function syncAlternativeArrows() {
    const track = document.getElementById('pharmacy-alternative-track');

    if (!track) {
        return;
    }

    // The arrows are physical: the left one scrolls left. A right-to-left track runs scrollLeft
    // from -max up to 0 instead of 0 to max, so the bounds move rather than the arrows.
    const max = track.scrollWidth - track.clientWidth;
    const rtl = getComputedStyle(track).direction === 'rtl';
    const lowest = rtl ? -max : 0;
    const highest = rtl ? 0 : max;
    const wrap = track.parentElement;

    wrap.querySelector('.idt-alt__nav--prev')?.toggleAttribute('hidden', track.scrollLeft <= lowest + 1);
    wrap.querySelector('.idt-alt__nav--next')?.toggleAttribute('hidden', track.scrollLeft >= highest - 1);
}

$(function () {
    const track = document.getElementById('pharmacy-alternative-track');

    if (!track) {
        return;
    }

    track.addEventListener('scroll', syncAlternativeArrows, {passive: true});
    track.addEventListener('scrollend', syncAlternativeArrows);
    syncAlternativeArrows();
});
$(window).on('load resize', syncAlternativeArrows);

$(document).on('click', '.pharmacy-alternative-scroll', function () {
    const track = document.getElementById('pharmacy-alternative-track');
    const slide = track.querySelector('.idt-alt__slide');
    const step = slide ? slide.getBoundingClientRect().width : track.clientWidth;

    track.scrollBy({left: step * Number(this.dataset.direction), behavior: 'smooth'});

    // Browsers without `scrollend` (older Safari) can leave the arrows one step stale.
    setTimeout(syncAlternativeArrows, 450);
});

function togglePharmacyStoreDrawer(open) {
    $('#pharmacy-store-drawer').toggleClass('open', open);
    $('#offcanvasOverlay').toggleClass('show', open);
    $('body').toggleClass('modal-open', open);
}

function syncPharmacyStoreTotals() {
    const $form = $('#pharmacy-store-form');
    const $enabled = $form.find('.pharmacy-store-variant').filter(function () {
        return $(this).find('.pharmacy-store-variant-toggle').is(':checked');
    });
    const usesVariations = $enabled.length > 0;

    $form.find('.pharmacy-store-plain').prop('disabled', usesVariations);

    if (!usesVariations) {
        return;
    }

    let total = 0;
    let lowestPrice = null;

    $enabled.each(function () {
        total += parseInt($(this).find('.pharmacy-store-variant-stock').val() || 0, 10);

        const price = parseFloat($(this).find('input[name$="[price]"]').val());

        if (!isNaN(price) && (lowestPrice === null || price < lowestPrice)) {
            lowestPrice = price;
        }
    });

    $('#pharmacy-store-stock').val(total);
    $('#pharmacy-store-price').val(lowestPrice === null ? '' : lowestPrice);
}

$(document).on('click', '.pharmacy-store-drawer-open', function () {
    $.get($(this).data('url')).done(function (data) {
        const $body = $('#pharmacy-store-drawer-body');

        $body.html(data.view);

        if (window.AppAjax) {
            window.AppAjax.mount($body);
        }

        const $storeSelect = $body.find('#pharmacy-store-select');

        if ($storeSelect.length) {
            $storeSelect.select2({
                dropdownParent: $body,
                placeholder: $storeSelect.data('placeholder'),
                ajax: {
                    url: $storeSelect.data('url'),
                    data: function (params) {
                        return {
                            q: params.term,
                            page: params.page,
                            module_id: $storeSelect.data('module-id'),
                            exclude_ids: $storeSelect.data('exclude-ids')
                        };
                    },
                    processResults: function (results) {
                        return {results: results};
                    }
                }
            });
        }

        syncPharmacyStoreTotals();
        togglePharmacyStoreDrawer(true);
    });
});

$(document).on('click', '.pharmacy-store-drawer-close, #offcanvasOverlay', function () {
    togglePharmacyStoreDrawer(false);
});

$(document).on('change', '.pharmacy-store-variant-toggle', function () {
    $(this).closest('.pharmacy-store-variant').find('.pharmacy-store-variant-fields').toggleClass('d-none', !this.checked);
    syncPharmacyStoreTotals();
});

$(document).on('input', '.pharmacy-store-variant input', syncPharmacyStoreTotals);

$(document).on('click', '.pharmacy-item-thumb', function () {
    $('#pharmacy-item-main-image').attr('src', $(this).data('src'));
    $('.pharmacy-item-thumb').removeClass('border-primary');
    $(this).addClass('border-primary');
});

let pharmacyStoreCategoryRequest = null;

$(document).on('change', '#pharmacy-store-select', function () {
    const $category = $('#pharmacy-store-category');

    if (!$category.length) {
        return;
    }

    if (pharmacyStoreCategoryRequest) {
        pharmacyStoreCategoryRequest.abort();
    }

    $category.find('option:not(:first)').remove();

    pharmacyStoreCategoryRequest = $.get($category.data('url'), {store_id: $(this).val()});

    pharmacyStoreCategoryRequest.done(function (data) {
        $category.find('option:not(:first)').remove();

        (data.categories || []).forEach(function (category) {
            $category.append($('<option>', {value: category.id, text: category.name}));
        });

        const required = !!data.has_categories;

        $category.prop('required', required);
        $('#pharmacy-store-category-section').toggleClass('d-none', !required);
    });
});

$(function () {
    const submitted = $('#pharmacy-request-submitted');

    if (submitted.length) {
        toastr.success(submitted.data('message'), submitted.data('title'), {
            closeButton: true,
            progressBar: true,
            toastClass: 'toast pharmacy-request-toast',
        });
    }
});
