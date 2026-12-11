"use strict";

/**
 * Thumbnail and gallery checks shared by the admin and vendor vehicle forms. Formats, size and
 * messages come from #vehicle-image-rules (rental::shared._vehicle-image-rules), which prints the
 * same values the server validates (VehicleFormInput::IMAGE_MAX_MB, IMAGE_FORMAT).
 *
 * Returns the error message for a file that breaks the rules, or null.
 */
window.vehicleImageError = function (file) {
    const $rules = $("#vehicle-image-rules");
    const formats = String($rules.data("formats") || "")
        .split(",")
        .map((format) => format.trim().toLowerCase())
        .filter(Boolean);
    const maxMb = parseFloat($rules.data("max-size")) || 1;
    const extension = (file.name.split(".").pop() || "").toLowerCase();

    if (!formats.includes(extension) || !/^image\//.test(file.type)) {
        return $rules.data("type-error");
    }
    if (file.size > maxMb * 1024 * 1024) {
        return $rules.data("size-error");
    }

    return null;
};

/** Keeps a multiple file input's real FileList in step with the previews shown for it. */
window.vehicleSyncFileInput = function (input, files) {
    if (typeof DataTransfer === "undefined") {
        return;
    }
    const transfer = new DataTransfer();
    files.forEach((file) => transfer.items.add(file));
    input.files = transfer.files;
};

/** Size check for vehicle documents (type is checked by the callers). Returns the message or null. */
window.vehicleDocumentError = function (file) {
    const $rules = $("#vehicle-image-rules");
    const maxMb = parseFloat($rules.data("document-max-size")) || 2;

    return file.size > maxMb * 1024 * 1024 ? $rules.data("document-size-error") : null;
};
