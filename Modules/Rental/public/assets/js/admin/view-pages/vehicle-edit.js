"use strict";

function getApplicablePrice() {
    let prices = [];

    if ($('input[name="trip_hourly"]').is(':checked')) {
        const hourlyInput = $('input[name="hourly_price"]');
        const val = parseFloat(hourlyInput.val());
        if (!isNaN(val)) prices.push(val);
    }

    if ($('input[name="trip_day_wise"]').is(':checked')) {
        const dayInput = $('input[name="day_wise_price"]');
        const val = parseFloat(dayInput.val());
        if (!isNaN(val)) prices.push(val);
    }

    if ($('input[name="trip_distance"]').is(':checked')) {
        const distanceInput = $('input[name="distance_price"]');
        const val = parseFloat(distanceInput.val());
        if (!isNaN(val)) prices.push(val);
    }

    return prices.length ? Math.min(...prices) : 0;
}

function validateDiscount() {
    const $input = $('#discount_input');
    const discountType = $('#discount_type').val();
    const inputValue = parseFloat($input.val());
    const applicablePrice = getApplicablePrice();

    if (isNaN(inputValue)) return;

    if (discountType === 'percent' && inputValue >= 100) {
        $input.val(99);
    } else if (discountType === 'amount' && inputValue > applicablePrice) {
        $input.val(applicablePrice);
    }
}

$(document).ready(function () {
    $('#discount_input').on('input', validateDiscount);
    $('#discount_type').on('change', validateDiscount);

    $('input[name="trip_hourly"], input[name="trip_day_wise"], input[name="trip_distance"], input[name="hourly_price"], input[name="day_wise_price"], input[name="distance_price"]').on('change input', function () {
        setTimeout(validateDiscount, 10); // slight delay so value updates are captured
    });
});

$(document).ready(function () {
    $('.single_file_input').on('change', function (event) {
        var file = event.target.files[0];
        var $card = $(event.target).closest('.upload-file');
        var $textbox = $card.find('.upload-file-textbox');
        var $imgElement = $card.find('.upload-file-img');
        var $removeBtn = $card.find('.remove-btn');

        // Same formats and size as the server (vehicle-image-rules.js).
        var error = file ? window.vehicleImageError(file) : null;
        if (error) {
            toastr.error(error, {
                CloseButton: true,
                ProgressBar: true
            });
            $(this).val('');
            event.stopImmediatePropagation();
            return;
        }

        if (file) {
            var reader = new FileReader();
            reader.onload = function (e) {
                $textbox.hide();
                $imgElement.attr('src', e.target.result).show();
                $removeBtn.css('opacity', 1);
            };
            reader.readAsDataURL(file);
        }
    });

    $('.upload-file').each(function () {
        var $card = $(this);
        var $textbox = $card.find('.upload-file-textbox');
        var $imgElement = $card.find('.upload-file-img');
        var $removeBtn = $card.find('.remove-btn');

        if ($imgElement.attr('src') && $imgElement.attr('src') !== window.location.href) {
            $textbox.hide();
            $imgElement.show();
        }
    });

    $('.remove-btn').click(function () {
        var $card = $(this).closest('.upload-file');
        $card.find('.single_file_input').val('');
        $card.find('.upload-file-img').attr('src',$card.find('.upload-file-img').attr('data-src') );
        $(this).css('opacity', 0);
    });

    // Reset puts back the open wizard step only (_vehicle-wizard-script); these are on step 1.
    $(document).on('vehicle-wizard:reset', function (event, step) {
        if (step !== 1) {
            return;
        }
        var $cards = $('.upload-file');
        $cards.each(function () {
            $(this).find('.single_file_input').val('');
            $(this).find('.upload-file-img').attr('src',$(this).find('.upload-file-img').attr('data-src') );
            $(this).find('.remove-btn').css('opacity', 0);
        });
    });
});

document.addEventListener("DOMContentLoaded", function () {
    const MAX_FILES = 5;
    const imageContainer = document.getElementById("image_container");
    const imageUploadWrapper = document.getElementById("image_upload_wrapper");
    const inputElement = document.querySelector(".multiple_image_input");
    // New uploads by name: the input's own FileList is rebuilt from this (vehicleSyncFileInput) so a
    // removed or rejected file is never sent and a second pick doesn't drop the first.
    const newFiles = new Map();
    let removedImages = [];

    inputElement.addEventListener("change", function (event) {
        const files = Array.from(event.target.files).filter((file) => !newFiles.has(file.name));
        const currentFiles = imageContainer.querySelectorAll(".image-single").length;

        if (currentFiles + files.length > MAX_FILES) {
            toastr.error($("#max_file_upload_limit_error_text").val() || ("You can upload a maximum of " + MAX_FILES + " files."), {
                CloseButton: true,
                ProgressBar: true
            });
            window.vehicleSyncFileInput(inputElement, Array.from(newFiles.values()));
            return;
        }

        files.forEach(file => {
            // Same formats and size as the server (vehicle-image-rules.js).
            const error = window.vehicleImageError(file);
            if (error) {
                toastr.error(error, {
                    CloseButton: true,
                    ProgressBar: true
                });
                return;
            }

            newFiles.set(file.name, file);
            const fileURL = URL.createObjectURL(file);
            const imageSingle = document.createElement("div");
            imageSingle.className = "image-single h-100 max-w-200px p-0";
            imageSingle.innerHTML = `
                <a href="javascript:void(0);" class="remove-btn" data-new-file="true">
                    <i class="tio-clear"></i>
                </a>
                <img class="img--vertical-2 rounded-10" width="200" height="100" loading="lazy" src="${fileURL}" alt="">
            `;
            imageSingle.querySelector(".remove-btn").dataset.fileName = file.name;
            imageContainer.appendChild(imageSingle);
        });

        window.vehicleSyncFileInput(inputElement, Array.from(newFiles.values()));
        toggleUploadWrapper();
    });

    imageContainer.addEventListener("click", function (event) {
        const removeBtn = event.target.closest(".remove-btn");
        if (!removeBtn) {
            return;
        }
        const fileName = removeBtn.getAttribute("data-file-name");
        if (removeBtn.dataset.newFile) {
            newFiles.delete(fileName);
            window.vehicleSyncFileInput(inputElement, Array.from(newFiles.values()));
        } else {
            // A saved image: the server drops it on save (removed_images).
            removedImages.push(fileName.split("/").pop());
            document.getElementById("removed_images").value = JSON.stringify(removedImages);
        }
        removeBtn.closest(".image-single").remove();
        toggleUploadWrapper();
    });

    function toggleUploadWrapper() {
        const currentFiles = imageContainer.querySelectorAll(".image-single").length;
        imageUploadWrapper.style.display = currentFiles >= MAX_FILES ? "none" : "block";
    }

    $(document).on("vehicle-wizard:reset", function (event, step) {
        if (step !== 1) {
            return;
        }
        const uploadedImages = imageContainer.querySelectorAll(".image-single:not([data-existing='true'])");
        uploadedImages.forEach(image => image.remove());
        newFiles.clear();
        window.vehicleSyncFileInput(inputElement, []);
        toggleUploadWrapper();
    });
});



$(document).ready(function () {
    const MAX_FILES = 5;
    const pdfContainer = document.getElementById("pdf-container");
    const documentUploadWrapper = document.getElementById("upload-wrapper");
    const uploadedFiles = new Map(); // Store files with unique names as keys
    const documentInput = document.querySelector('.multiple_document_input');

    // The input's own FileList is rebuilt from uploadedFiles (vehicleSyncFileInput), so a second pick
    // doesn't drop the first and a removed or rejected file is never sent.
    documentInput.addEventListener('change', function (event) {
        const files = Array.from(event.target.files);
        const currentFiles = pdfContainer.querySelectorAll(".pdf-single").length;

        // Same list as the server (VehicleFormInput::DOCUMENT_MIMES).
        if (files.some((file) => !/\.(pdf|jpe?g|png)$/i.test(file.name))) {
            toastr.error(this.dataset.typeError, {
                CloseButton: true,
                ProgressBar: true,
            });
            window.vehicleSyncFileInput(this, Array.from(uploadedFiles.values()));
            return;
        }

        if (currentFiles + files.length > MAX_FILES) {
            toastr.error(`You can upload a maximum of ${MAX_FILES} files.`, {
                CloseButton: true,
                ProgressBar: true,
            });
            window.vehicleSyncFileInput(this, Array.from(uploadedFiles.values()));
            return;
        }

        files.forEach((file) => {
            // Same size as the server (vehicle-image-rules.js).
            const sizeError = window.vehicleDocumentError(file);
            if (sizeError) {
                toastr.error(sizeError, {
                    CloseButton: true,
                    ProgressBar: true,
                });
                return;
            }

            if (!uploadedFiles.has(file.name)) {
                uploadedFiles.set(file.name, file); // Store the file with its name as the key

                const fileURL = URL.createObjectURL(file);
                const fileName = file.name;
                const fileType = file.type;

                const pdfSingle = document.createElement("div");
                pdfSingle.className = "pdf-single";
                pdfSingle.setAttribute("data-file-name", fileName);
                pdfSingle.setAttribute("data-pdf-url", fileURL);

                const iconSrc = fileType.startsWith("image/") ?
                    document.getElementById("default_image").getAttribute("data-url") :
                    document.getElementById("default_document").getAttribute("data-url");

                const defaultBlank = document.getElementById("default_blank").getAttribute("data-url");
                pdfSingle.innerHTML = `
                    <div class="pdf-frame">
                        <canvas class="pdf-preview display-none"></canvas>
                        <img class="pdf-thumbnail" src="${defaultBlank}" alt="File Thumbnail">
                    </div>
                    <div class="overlay">
                        <a href="javascript:void(0);" class="remove-btn" data-file-name="${file.name}">
                            <i class="tio-clear"></i>
                        </a>
                        <div class="pdf-info d-flex gap-10px align-items-center">
                            <img src="${iconSrc}" width="34" alt="File Type Logo">
                            <div class="fs-13 text--title d-flex flex-column">
                                <span class="file-name">${fileName}</span>
                                <span class="opacity-50">Click to view the file</span>
                            </div>
                        </div>
                    </div>
                `;

                pdfContainer.appendChild(pdfSingle);
                renderFileThumbnail(pdfSingle, fileType);

                toastr.success("File added successfully.", {
                    CloseButton: true,
                    ProgressBar: true,
                });
            }
        });
        window.vehicleSyncFileInput(this, Array.from(uploadedFiles.values()));
        toggleUploadWrapper();
    });

    window.removedDocuments = [];

    pdfContainer.addEventListener("click", function (event) {
        if (event.target.closest(".remove-btn")) {
            const removeBtn = event.target.closest(".remove-btn");
            const fileName = removeBtn.getAttribute("data-file-name");
            removeDocument(fileName, removeBtn);
        } else if (event.target.closest(".pdf-single")) {
            const pdfSingle = event.target.closest(".pdf-single");
            const fileUrl = pdfSingle.getAttribute("data-pdf-url");
            window.open(fileUrl, "_blank");
        }
    });

    function removeDocument(fileName, element) {
        const documentName = fileName.split("/").pop();
        removedDocuments.push(documentName);
        document.getElementById("removed_documents").value = JSON.stringify(removedDocuments);
        element.closest(".pdf-single").remove();
        uploadedFiles.delete(fileName);
        window.vehicleSyncFileInput(documentInput, Array.from(uploadedFiles.values()));
        toggleUploadWrapper();
    }

    function toggleUploadWrapper() {
        const currentFiles = pdfContainer.querySelectorAll(".pdf-single").length;
        documentUploadWrapper.style.display = currentFiles >= MAX_FILES ? "none" : "block";
    }

    async function renderFileThumbnail(element, fileType) {
        const fileUrl = element.getAttribute("data-pdf-url");
        const canvas = element.querySelector(".pdf-preview");
        const thumbnail = element.querySelector(".pdf-thumbnail");

        if (fileType.startsWith("image/")) {
            thumbnail.src = fileUrl;
        } else if (fileType === "application/pdf") {
            try {
                const ctx = canvas.getContext("2d");
                const loadingTask = pdfjsLib.getDocument(fileUrl);
                const pdf = await loadingTask.promise;
                const page = await pdf.getPage(1);

                const viewport = page.getViewport({ scale: 0.5 });
                canvas.width = viewport.width;
                canvas.height = viewport.height;

                await page.render({ canvasContext: ctx, viewport }).promise;
                thumbnail.src = canvas.toDataURL();
            } catch (error) {
                console.error("Error rendering PDF thumbnail:", error);
            }
        } else {
            thumbnail.src = document.getElementById("default_blank").getAttribute("data-url");
        }

        thumbnail.style.display = "block";
        canvas.style.display = "none";
    }

    $(document).on('vehicle-wizard:reset', function (event, step) {
        if (step !== 1) {
            return;
        }
        const uploadedDocuments = pdfContainer.querySelectorAll(".pdf-single:not([data-existing='true'])");
        uploadedDocuments.forEach((doc) => doc.remove());
        uploadedFiles.clear();
        window.vehicleSyncFileInput(documentInput, []);
        documentUploadWrapper.style.display = "block";
    });
});


document.addEventListener("DOMContentLoaded", function() {

    async function renderFileThumbnail(element) {
        const fileUrl = element.getAttribute("data-pdf-url");
        const canvas = element.querySelector(".pdf-preview");
        const thumbnail = element.querySelector(".pdf-thumbnail");
        const fileNameSpan = element.querySelector(".file-name");

        const fullFileName = fileUrl.split('/').pop();
        const fileExtension = fullFileName.split('.').pop().toLowerCase();
        const fileNameWithoutExtension = fullFileName.replace(/\.[^/.]+$/, '');

        const truncatedFileName =
            fileNameWithoutExtension.length > 20 ?
                `${fileNameWithoutExtension.substring(0, 17)}...` :
                fileNameWithoutExtension;
        const displayedFileName = `${truncatedFileName}.${fileExtension}`;

        fileNameSpan.textContent = displayedFileName;

        if (fileExtension === "pdf") {
            const ctx = canvas.getContext("2d");

            try {
                const loadingTask = pdfjsLib.getDocument(fileUrl);
                const pdf = await loadingTask.promise;
                const page = await pdf.getPage(1);

                const viewport = page.getViewport({
                    scale: 0.5
                });
                canvas.width = viewport.width;
                canvas.height = viewport.height;

                await page.render({
                    canvasContext: ctx,
                    viewport
                }).promise;

                thumbnail.src = canvas.toDataURL();
            } catch (error) {
                console.error("Error rendering PDF thumbnail:", error);

                thumbnail.src = document.getElementById("default_blank").getAttribute("data-url");
            }
        } else if (["jpg", "jpeg", "png", "gif", "bmp", "webp"].includes(fileExtension)) {
            thumbnail.src = fileUrl;
        } else {
             const fileIconPath = `${document.getElementById("default_blank_icon").getAttribute("data-url")}/${fileExtension}.png`;
            const fallbackIconPath =
                document.getElementById("default_blank").getAttribute("data-url");
            const iconExists = await checkFileIconExistence(fileIconPath);
            thumbnail.src = iconExists ? fileIconPath : fallbackIconPath;
        }


        thumbnail.style.display = "block";
        canvas.style.display = "none";
    }

    async function checkFileIconExistence(iconPath) {
        return new Promise((resolve) => {
            const img = new Image();
            img.onload = () => resolve(true);
            img.onerror = () => resolve(false);
            img.src = iconPath;
        });
    }

    document.querySelectorAll(".pdf-single").forEach(renderFileThumbnail);


    document.addEventListener("DOMContentLoaded", function () {
        document.querySelectorAll(".pdf-single").forEach((element) => {
            element.addEventListener("click", function () {
                const fileUrl = this.getAttribute("data-pdf-url");
                window.open(fileUrl, "_blank");
            });
        });
    });


});
$(document).ready(function () {
    toggleButton();

    $('input[name="multiple_vehicles"]').change(function () {
        toggleButton();
    });

    function toggleButton() {
        if ($('input[name="multiple_vehicles"]').is(':checked')) {
            $('.add-btn').show();
            $('.multiple-vehicles').removeClass('d-none').addClass('d-flex');
        } else {
            $('.multiple-vehicles').addClass('d-none').removeClass('d-flex');
            $('.add-btn').hide();
            $('.new-added').not('#input-container').remove();
        }
    }

    // One more VIN / plate row (_vehicle-wizard-identity-rows); both values are required per unit.
    $(document).on('click', '.add-btn', function () {
        var $btn = $(this);
        var $row = $('<div class="d-flex gap-20px flex-column flex-md-row equal-width new-added">\
            <div class="form-group mb-0">\
                <label class="input-label"></label>\
                <input type="text" name="vehicle[vin_number][]" class="form-control" maxlength="255" required>\
            </div>\
            <div class="form-group mb-0">\
                <label class="input-label"></label>\
                <input type="text" name="vehicle[license_plate_number][]" class="form-control" maxlength="255" required>\
            </div>\
            <button type="button" class="btn vin-remove-btn shadow-none text--danger p-0 fs-32 lh--1 text-left mt-md-4">\
                <i class="tio-clear-circle-outlined"></i>\
            </button>\
        </div>');
        $row.find('label').eq(0).text($btn.data('vin')).append('<span class="text-danger">*</span>');
        $row.find('label').eq(1).text($btn.data('license')).append('<span class="text-danger">*</span>');
        $row.find('input').eq(0).attr('placeholder', $btn.data('vin-placeholder'));
        $row.find('input').eq(1).attr('placeholder', $btn.data('license-placeholder'));

        $row.insertAfter($btn.closest('.card-body').find('.equal-width').last());
    });

    $(document).on('click', '.vin-remove-btn', function () {
        $(this).closest('.equal-width').remove();
    });

    $(document).on('click', '.remove-btn', function () {
        $(this).closest('.equal-width').remove();
    });
});


$(document).ready(function () {
const $tripHourly = $('input[name="trip_hourly"]');
    const $tripDistance = $('input[name="trip_distance"]');
    const $tripDayWise = $('input[name="trip_day_wise"]');
    const $hourlyPrice = $('input[name="hourly_price"]');
    const $distancePrice = $('input[name="distance_price"]');
    const $dayWisePrice = $('input[name="day_wise_price"]');

    function updateInputs() {
    const inputs = [
        { checkbox: $tripHourly, input: $hourlyPrice },
        { checkbox: $tripDayWise, input: $dayWisePrice },
        { checkbox: $tripDistance, input: $distancePrice }
    ];
    const checkedItems = inputs.filter(i => i.checkbox.is(':checked'));

    if (checkedItems.length === 0) {
        $tripHourly.prop('checked', true);
        $hourlyPrice.prop('disabled', false);
        checkedItems.push({ checkbox: $tripHourly, input: $hourlyPrice });
    }
    let colClass = 'col-12';
    if (checkedItems.length === 2) colClass = 'col-6';
    if (checkedItems.length === 3) colClass = 'col-4';

    inputs.forEach(({ checkbox, input }) => {
        const parentDiv = input.closest('.col-hide');
        if (checkbox.is(':checked')) {
            input.prop('disabled', false);
            parentDiv.removeClass('col-12 col-6 col-4').addClass(colClass).show();
        } else {
            input.prop('disabled', true);
            parentDiv.hide();
        }
    });
    }

    $tripHourly.change(updateInputs);
    $tripDistance.change(updateInputs);
    $tripDayWise.change(updateInputs);

    updateInputs();
});

$(document).ready(function() {
    $('#pickup_zones12').select2({
        placeholder: "Type and press Enter",
        tags: true,
        // No space: "family car" is one tag.
        tokenSeparators: [',', ';'],
        createTag: function(params) {
            return {
                id: params.term,
                text: params.term
            };
        },
        insertTag: function (data, tag) {
            data.push(tag);
        }
    });
});
