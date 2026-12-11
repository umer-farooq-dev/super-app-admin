"use strict";
$(document).ready(function () {
    const MAX_FILES = 5;
    const imageContainer = document.getElementById("image_container");
    const uploadWrapper = document.getElementById("image_upload_wrapper");
    const inputElement = document.querySelector('.multiple_image_input');
    // Picked files by name: the input's own FileList is rebuilt from this (vehicleSyncFileInput) so a
    // removed or rejected file is never sent and a second pick doesn't drop the first.
    const newFiles = new Map();
    inputElement.addEventListener('change', function (event) {
        const files = Array.from(event.target.files).filter((file) => !newFiles.has(file.name));
        const currentFiles = imageContainer.querySelectorAll(".image-single").length;

        if (currentFiles + files.length > MAX_FILES) {
            toastr.error($('#max_file_upload_limit_error_text').val() + ' ' + MAX_FILES , {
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
                <a href="javascript:void(0);" class="remove-btn">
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
        const button = event.target.closest(".remove-btn");
        if (button) {
            event.stopPropagation();
            newFiles.delete(button.dataset.fileName);
            window.vehicleSyncFileInput(inputElement, Array.from(newFiles.values()));
            button.closest(".image-single").remove();
            toggleUploadWrapper();
        }
    });
    function toggleUploadWrapper() {
        const currentFiles = imageContainer.querySelectorAll(".image-single").length;
        uploadWrapper.style.display = currentFiles >= MAX_FILES ? "none" : "block";
    }

    // Reset clears the open wizard step only (_vehicle-wizard-script); images are on step 1.
    $(document).on('vehicle-wizard:reset', function (event, step) {
        if (step !== 1) {
            return;
        }
        const uploadedImages = imageContainer.querySelectorAll(".image-single");
        uploadedImages.forEach(image => image.remove());

        newFiles.clear();
        window.vehicleSyncFileInput(inputElement, []);

        uploadWrapper.style.display = "block";
    });

});

$(document).ready(function () {
    const MAX_FILES = 5;
    const pdfContainer = $("#pdf-container");
    const documentUploadWrapper = $("#upload-wrapper");
    const uploadedFiles = new Map();

    // Fetch asset URLs from data attributes
    const fileAssets = $("#file-assets");
    const pictureIcon = fileAssets.data("picture-icon");
    const documentIcon = fileAssets.data("document-icon");
    const blankThumbnail = fileAssets.data("blank-thumbnail");

    // The input's own FileList is rebuilt from uploadedFiles (vehicleSyncFileInput), so a second pick
    // doesn't drop the first and a removed or rejected file is never sent.
    $(".multiple_document_input").on("change", function (event) {
        const files = Array.from(event.target.files);
        const currentFiles = pdfContainer.find(".pdf-single").length;

        // Same list as the server (VehicleFormInput::DOCUMENT_MIMES).
        if (files.some((file) => !/\.(pdf|jpe?g|png)$/i.test(file.name))) {
            toastr.error($(this).data("type-error"), {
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
                uploadedFiles.set(file.name, file);

                const fileURL = URL.createObjectURL(file);
                const fileName = file.name;
                const fileType = file.type;
                const iconSrc = fileType.startsWith("image/") ? pictureIcon : documentIcon;

                const pdfSingle = $(`
                    <div class="pdf-single" data-file-name="${fileName}" data-file-url="${fileURL}">
                        <div class="pdf-frame">
                            <canvas class="pdf-preview display-none"></canvas>
                            <img class="pdf-thumbnail" src="${blankThumbnail}" alt="File Thumbnail">
                        </div>
                        <div class="overlay">
                            <a href="javascript:void(0);" class="remove-btn">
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
                    </div>
                `);

                pdfContainer.append(pdfSingle);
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

    // Remove file on clicking remove button
    pdfContainer.on("click", ".remove-btn", function (event) {
        event.stopPropagation();
        const pdfSingle = $(this).closest(".pdf-single");
        const fileName = pdfSingle.data("file-name");

        uploadedFiles.delete(fileName);
        window.vehicleSyncFileInput($(".multiple_document_input")[0], Array.from(uploadedFiles.values()));
        pdfSingle.remove();
        toggleUploadWrapper();
    });

    // Open file on click
    pdfContainer.on("click", ".pdf-single", function () {
        const fileURL = $(this).data("file-url");
        window.open(fileURL, "_blank");
    });

    function toggleUploadWrapper() {
        const currentFiles = pdfContainer.find(".pdf-single").length;
        documentUploadWrapper.toggle(currentFiles < MAX_FILES);
    }

    async function renderFileThumbnail(element, fileType) {
        const fileUrl = element.data("file-url");
        const canvas = element.find(".pdf-preview")[0];
        const thumbnail = element.find(".pdf-thumbnail")[0];

        try {
            if (fileType.startsWith("image/")) {
                thumbnail.src = fileUrl;
            } else if (fileType === "application/pdf") {
                const ctx = canvas.getContext("2d");
                const loadingTask = pdfjsLib.getDocument(fileUrl);
                const pdf = await loadingTask.promise;
                const page = await pdf.getPage(1);

                const viewport = page.getViewport({ scale: 0.5 });
                canvas.width = viewport.width;
                canvas.height = viewport.height;

                await page.render({ canvasContext: ctx, viewport }).promise;
                thumbnail.src = canvas.toDataURL();
            } else {
                thumbnail.src = blankThumbnail;
            }

            $(thumbnail).show();
            $(canvas).hide();
        } catch (error) {
            console.error("Error rendering file thumbnail:", error);
        }
    }

    $(document).on("vehicle-wizard:reset", function (event, step) {
        if (step !== 1) {
            return;
        }
        $(".pdf-single").remove();
        uploadedFiles.clear();
        window.vehicleSyncFileInput($(".multiple_document_input")[0], []);
        documentUploadWrapper.show();
    });
});

