"use strict";
$(function() {
    $('.offcanvas').on('click', function() {
        $('.offcanvas, .floating--date').removeClass('active')
    })
    $('.floating-date-toggler').on('click', function() {
        $('.offcanvas, .floating--date').toggleClass('active')
    })

    let admin_zone_id = $('#data-set').data('admin-zone-id');
    if(admin_zone_id){
        $('#choice_zones').trigger('change');
    }
});

function readURL(input, viewer) {
    if (input.files && input.files[0]) {
        let reader = new FileReader();
        reader.onload = function(e) {
            $('#' + viewer).attr('src', e.target.result);
        }
        reader.readAsDataURL(input.files[0]);
    }
}


$("#vendor_form").on('keydown', function(e) {
    if (e.keyCode === 13) {
        e.preventDefault();
    }
})
$('#reset_btn').click(function() {
    $('#choice_zones').val(null).trigger('change');
    $(".multiple-select2").val(null).trigger("change");
    $('#module_id').val(null).trigger('change');
    $('#coordinates').val(null);
    $('#latitude').val(null);
    $('#longitude').val(null);
})
let zone_id = 0;
$('#choice_zones').on('change', function() {
    if ($(this).val()) {
        zone_id = $(this).val();
    }
});

$('#module_id').select2({
    ajax: {
        url: $('#data-set').data('get-all-modules-url'),
        data: function(params) {
            return {
                q: params.term,
                page: params.page,
                zone_id: zone_id
            };
        },
        processResults: function(data) {
            return {
                results: data
            };
        },
        __port: function(params, success, failure) {
            let $request = $.ajax(params);

            $request.then(success);
            $request.fail(failure);

            return $request;
        }
    }
});
$('.delivery-time').on('click', function() {
    let min = $("#minimum_delivery_time").val();
    let max = $("#maximum_delivery_time").val();
    let type = $("#delivery_time_type").val();
    $("#floating--date").removeClass('active');
    $("#time_view").val(min + ' to ' + max + ' ' + type);

})
        $(document).on('ready', function() {
            $(document).on('keyup', 'input[name="password"]', function() {
                const password = $(this).val();
                const feedback = $('#password-feedback');

                const minLength = password.length >= 8;
                const hasLowerCase = /[a-z]/.test(password);
                const hasUpperCase = /[A-Z]/.test(password);
                const hasNumber = /[0-9]/.test(password);
                const hasSymbol = /[!@#$%^&*(),.?":{}|<>]/.test(password);

                if (minLength && hasLowerCase && hasUpperCase && hasNumber && hasSymbol) {
                    feedback.text($('#data-set').data('password-valid'));
                    feedback.removeClass('invalid').addClass('valid');
                    feedback.removeClass('password-feedback');

                } else {
                    feedback.text($('#data-set').data('password-invalid'));
                    feedback.removeClass('valid').addClass('invalid');
                    feedback.removeClass('password-feedback');

                }
            });

            $(document).on('keyup', 'input[name="confirmPassword"]', function() {
                const password = $('input[name="password"]').val();
                const confirmPassword = $(this).val();
                const feedback = $('#invalid-feedback');

                if (confirmPassword == password && confirmPassword.length > 0) {
                    feedback.text($('#data-set').data('password-matched'));
                    feedback.removeClass('invalid').addClass('valid');
                    feedback.removeClass('invalid-feedback');

                } else {
                    feedback.text($('#data-set').data('password-not-matched'));
                    feedback.removeClass('valid').addClass('invalid');
                    feedback.removeClass('invalid-feedback');

                }
            });






            $('#nextStep').on('click', function (e) {
                const dataSet = document.getElementById("data-set");

                const messages = {
                    storeLogoRequired: dataSet.getAttribute("data-store-logo-required"),
                    storeNameRequired: dataSet.getAttribute("data-store-name-required"),
                    storeAddressRequired: dataSet.getAttribute("data-store-address-required"),
                    selectZone: dataSet.getAttribute("data-select-zone"),
                    mapLatLongRequired: dataSet.getAttribute("data-map-latlong-required"),
                    taxRequired: dataSet.getAttribute("data-tax-required"),
                    pickupZoneRequired: dataSet.getAttribute("data-pickup-zone-required"),
                    minDeliveryTimeRequired: dataSet.getAttribute("data-min-delivery-time-required"),
                    maxDeliveryTimeRequired: dataSet.getAttribute("data-max-delivery-time-required"),
                    vendorRequired: dataSet.getAttribute("data-vendor-required"),
                    firstNameRequired: dataSet.getAttribute("data-first-name-required"),
                    lastNameRequired: dataSet.getAttribute("data-last-name-required"),
                    phoneRequired: dataSet.getAttribute("data-phone-required"),
                    emailRequired: dataSet.getAttribute("data-email-required"),
                    passwordRequired: dataSet.getAttribute("data-password-required"),
                    confirmPasswordMismatch: dataSet.getAttribute("data-confirm-password-mismatch"),
                };

                {
                    if ($('#default_name').val().length === 0) {
                        toastr.error(messages.storeNameRequired);
                        e.preventDefault();
                    } else if ($('#default_address').val().length === 0) {
                        toastr.error(messages.storeAddressRequired);
                        e.preventDefault();
                    } else if (!$('#choice_zones').val()) {
                        toastr.error(messages.selectZone);
                        e.preventDefault();
                    } else if ($('#latitude').val().length === 0) {
                        toastr.error(messages.mapLatLongRequired);
                        e.preventDefault();
                    } else if ($('#longitude').val().length === 0) {
                        toastr.error(messages.mapLatLongRequired);
                        e.preventDefault();
                    } else if ($('#pickup_zones').val().length === 0) {
                        toastr.error(messages.pickupZoneRequired);
                        e.preventDefault();
                    } else if ($('#min').val().length === 0) {
                        toastr.error(messages.minDeliveryTimeRequired);
                        e.preventDefault();
                    } else if ($('#max').val().length === 0) {
                        toastr.error(messages.maxDeliveryTimeRequired);
                        e.preventDefault();
                    } else if ($('#vendor_id').length && !$('#vendor_id').val()) {
                        // The provider belongs to an existing vendor; the owner's sign-in is
                        // no longer entered here (multi-store plan, decision #9).
                        toastr.error(messages.vendorRequired);
                        e.preventDefault();
                    } else if ($('#phone').val().length < 5) {
                        toastr.error(messages.phoneRequired);
                        e.preventDefault();
                    } else if ($('#email').val().length === 0) {
                        toastr.error(messages.emailRequired);
                        e.preventDefault();
                    } else {
                        showStep(2);
                    }
                }
            });



            $('#backBusinessSetup').on('click', function () {
                showStep(1);
            });

        });


        function showStep(step) {
            $('#businessSetup').toggleClass('d-none', step !== 1);
            $('#businessPlan').toggleClass('d-none', step !== 2);
            $('.pcf-step').each(function () {
                const index = Number($(this).data('step'));
                $(this).toggleClass('is-active', index === step).toggleClass('is-done', index < step);
            });
            $(window).scrollTop(0);
        }

        $('input[name="plan_choice"]').on('change', function () {
            const commission = this.value === 'commission';
            $('#business_plan').val(commission ? 'commission-base' : 'subscription-base');
            $('#package_id').val(commission ? '' : this.value);
        });
        $('#reset-btn').on('click', function() {
            location.reload()
        })
   $.fn.select2DynamicDisplay = function () {
            const limit = 100;
            function updateDisplay($element) {
                var $rendered = $element
                    .siblings(".select2-container")
                    .find(".select2-selection--multiple")
                    .find(".select2-selection__rendered");
                var $container = $rendered.parent();
                var containerWidth = $container.width();
                var totalWidth = 0;
                var itemsToShow = [];
                var remainingCount = 0;

                 var selectedItems = $element.select2("data");

                 var $tempContainer = $("<div>")
                    .css({
                        display: "inline-block",
                        padding: "0 15px",
                        "white-space": "nowrap",
                        visibility: "hidden",
                    })
                    .appendTo($container);

                 selectedItems.forEach(function (item) {
                    var $tempItem = $("<span>")
                        .text(item.text)
                        .css({
                            display: "inline-block",
                            padding: "0 12px",
                            "white-space": "nowrap",
                        })
                        .appendTo($tempContainer);

                    var itemWidth = $tempItem.outerWidth(true);

                    if (totalWidth + itemWidth <= containerWidth - 40) {
                        totalWidth += itemWidth;
                        itemsToShow.push(item);
                    } else {
                        remainingCount = selectedItems.length - itemsToShow.length;
                        return false;
                    }
                });

                $tempContainer.remove();

                const $searchForm = $rendered.find(".select2-search");

                var html = "";
                itemsToShow.forEach(function (item) {
                    html += `<li class="name">
                                        <span>${item.text}</span>
                                        <span class="close-icon" data-id="${item.id}">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" fill="currentColor" class="bi bi-x-lg" viewBox="0 0 16 16">
                                                <path d="M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8z"/>
                                            </svg>
                                        </span>
                                        </li>`;
                });
                if (remainingCount > 0) {
                    html += `<li class="ms-auto">
                                        <div class="more">+${remainingCount}</div>
                                        </li>`;
                }

                if (selectedItems.length < limit) {
                    html += $searchForm.prop("outerHTML");
                }

                $rendered.html(html);

                function debounce(func, wait) {
                    let timeout;
                    return function (...args) {
                        clearTimeout(timeout);
                        timeout = setTimeout(() => func.apply(this, args), wait);
                    };
                }

                $(".select2-search input").on(
                    "input",
                    debounce(function () {
                        const inputValue = $(this).val().toLowerCase();
                        const $listItems = $(".select2-results__options li");
                        let matches = 0;

                        $listItems.each(function () {
                            const itemText = $(this).text().toLowerCase();
                            const isMatch = itemText.includes(inputValue);
                            $(this).toggle(isMatch);
                            if (isMatch) matches++;
                        });

                        if (matches === 0) {
                            $(".select2-results__options").append(
                                '<li class="no-results">No results found</li>'
                            );
                        } else {
                            $(".no-results").remove();
                        }
                    }, 100)
                );

                $(".select2-search input").on("keydown", function (e) {
                    if (e.which === 13) {
                        e.preventDefault();
                        const inputValue = $(this).val().toLowerCase();
                        const $listItems = $(".select2-results__options li:not(.no-results)");
                        const matchedItem = $listItems.filter(function () {
                            return $(this).text().toLowerCase() === inputValue;
                        });

                        if (matchedItem.length > 0) {
                            matchedItem.trigger("mouseup");
                        }

                        $(this).val("");
                    }
                });
            }
            return this.each(function () {
                var $this = $(this);

                $this.select2({
                    tags: true,
                    maximumSelectionLength: limit,
                    placeholder: $('#data-set').data('select_pickup_zone'),
                });

                 $this.on("change", function () {
                    updateDisplay($this);
                });

                 updateDisplay($this);

                $(window).on("resize", function () {
                    updateDisplay($this);
                });
                $(window).on("load", function () {
                    updateDisplay($this);
                });

                 $(document).on(
                    "click",
                    ".select2-selection__rendered .close-icon",
                    function (e) {
                        e.stopPropagation();
                        var $removeIcon = $(this);
                        var itemId = $removeIcon.data("id");
                        var $this2 = $removeIcon
                            .closest(".select2")
                            .siblings(".multiple-select2");
                        $this2.val(
                            $this2.val().filter(function (id) {
                                return id != itemId;
                            })
                        );
                        $this2.trigger("change");
                    }
                );
            });
        };
        $(".multiple-select2").select2DynamicDisplay();

