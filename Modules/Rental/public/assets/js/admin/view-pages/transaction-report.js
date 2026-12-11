"use strict";


document.addEventListener("DOMContentLoaded", function () {
    $(".js-data-example-ajax").each(function () {
        let $select = $(this);
        let url = $select.data("get-provider-url");
        let moduleId = $select.data("module-id");

        if (!url) {
            console.error("Select2: Missing data-url attribute.");
            return;
        }

        $select.select2({
            ajax: {
                url: url,
                data: function (params) {
                    let requestData = {
                        q: params.term,
                        page: params.page
                    };

                    let zoneId = $.isNumeric($("#zone").val()) ? $("#zone").val() : $select.data("zone-id");
                    if (zoneId) {
                        requestData.zone_ids = [zoneId];
                    }

                    if (moduleId) {
                        requestData.module_id = moduleId;
                    }

                    return requestData;
                },
                processResults: function (data) {
                    return {
                        results: data
                    };
                },
                __port: function (params, success, failure) {
                    let $request = $.ajax(params);
                    $request.then(success);
                    $request.fail(failure);
                    return $request;
                }
            }
        });
    });

    $("#zone").on("change", function () {
        $("#rental_txn_provider").val(null).trigger("change");
    });

    $("#rental_txn_duration").on("change", function () {
        let custom = $(this).val() === "custom";
        $("#rental_txn_custom_range").toggleClass("d-none", !custom).find("input").prop("disabled", !custom).prop("required", custom);
    });
});
