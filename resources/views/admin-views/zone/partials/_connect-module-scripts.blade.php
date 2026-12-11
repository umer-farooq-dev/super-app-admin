<script>
    "use strict";

    window.openConnectModuleDrawer = function (url) {
        $('body > #connect-module-disconnect-warning-modal').remove();
        $('#connect-module-view').html('<div class="d-flex justify-content-center py-5"><span class="spinner-border text--primary" role="status"></span></div>');
        $('#offcanvas__connect_module').addClass('open');
        $('#offcanvasOverlay').addClass('show');
        $('body').addClass('modal-open');

        $.get(url, function (data) {
            $('#connect-module-view').html(data.view);
            relocateDisconnectWarningModal();
            $('#connect_modules').select2({ dropdownParent: $('#offcanvas__connect_module') });
            renderCodLimitRows();
            if (window.renderModuleNotes) { window.renderModuleNotes(); }
            if (window.syncCodLimitCardVisibility) { window.syncCodLimitCardVisibility(); }
        }).fail(function () {
            closeConnectModuleDrawer();
            toastr.error(@json(translate('Could not open connect module. Please try again.')));
        });
    };

    window.connectModuleUrl = function (zoneId) {
        return @json(route('admin.business-settings.zone.connect-module', ['id' => '__ZONE__']))
            .replace('__ZONE__', encodeURIComponent(zoneId));
    };

    $(document).on('click', '.offcanvas-trigger[data-url]', function (e) {
        e.preventDefault();
        try { $(this).tooltip('hide'); } catch (err) {}
        $('.tooltip').remove();
        openConnectModuleDrawer($(this).data('url'));
    });

    function isCodExemptModuleType(moduleType) {
        return window.connectModuleState && !!window.connectModuleState.moduleNotes[moduleType];
    }

    window.renderCodLimitRows = function (preferStored) {
        let state = window.connectModuleState;
        let container = $('#cod-limit-rows');
        if (!state || !container.length) { return; }

        let typed = {};
        if (! preferStored) {
            container.find('.cm-cod-row__input').each(function () {
                typed[$(this).data('module')] = $(this).val();
            });
        }

        let template = document.getElementById('cod-limit-row-template');
        container.empty();

        let selected = $('#connect_modules').find('option:selected');
        let eligible = selected.filter(function () {
            return !isCodExemptModuleType($(this).data('module-type'));
        });
        $('#cod-limit-empty').toggleClass('d-none', eligible.length > 0);

        eligible.each(function () {
            let moduleId = $(this).val();
            let moduleName = $(this).text().trim();
            let row = $(template.content.cloneNode(true));

            row.find('.cm-cod-row__name').text(state.moduleLabel + ': ' + moduleName);
            row.find('.cm-cod-row__hint').text(state.codHint);
            row.find('.cm-cod-row__field-label').text(state.fieldLabel);

            let stored = state.codLimits[moduleId];
            row.find('.cm-cod-row__input')
                .attr('name', 'max_cod_order_amount[' + moduleId + ']')
                .attr('data-module', moduleId)
                .val(typed[moduleId] !== undefined ? typed[moduleId] : (stored > 0 ? stored : ''));

            container.append(row);
        });
    };

    window.renderModuleNotes = function () {
        let state = window.connectModuleState;
        let container = $('#module-notes');
        if (!state || !container.length) { return; }

        container.empty();

        let seen = {};
        $('#connect_modules').find('option:selected').each(function () {
            let moduleType = $(this).data('module-type');
            let note = state.moduleNotes[moduleType];

            if (!note || seen[moduleType]) { return; }
            seen[moduleType] = true;

            let text = note.text;
            let body = $('<span></span>');

            if (note.linkUrl) {
                body.text(text + ': ').append(
                    $('<a></a>').attr('href', note.linkUrl)
                        .addClass('fz-12px font-semibold info-dark text-decoration-underline')
                        .text(note.linkLabel)
                ).append(document.createTextNode('.'));
            } else {
                body.text(text);
            }

            container.append(
                $('<div class="info-notes-bg px-3 py-2 rounded fz-11 gap-2 d-flex mb-20"></div>')
                    .append($('<img alt="">').attr('src', state.infoIconUrl))
                    .append(body)
            );
        });
    };

    $(document).on('reset', '#connect-module-form', function () {
        setTimeout(function () {
            let state = window.connectModuleState;
            if (state) {
                $('#connect_modules').val(state.initialModuleIds).trigger('change');
            }
            renderCodLimitRows(true);
        }, 0);
    });

    $(document).on('change', '#connect_modules', function () {
        renderCodLimitRows();
        renderModuleNotes();
    });

    window.syncCodLimitCardVisibility = function () {
        let codEnabled = $('#connect-cash_on_delivery').is(':checked');
        $('#cod-limit-card').toggleClass('d-none', !codEnabled);
        if (!codEnabled) {
            $('#max_cod_status').prop('checked', false);
            $('#cod-limit-card').removeClass('is-open');
            $('#cod-limit-body').addClass('d-none');
        }
    };

    $(document).on('change', '#connect-cash_on_delivery', syncCodLimitCardVisibility);

    $(document).on('change', '#max_cod_status', function () {
        $('#cod-limit-card').toggleClass('is-open', this.checked);
        $('#cod-limit-body').toggleClass('d-none', !this.checked);
        if (this.checked) { renderCodLimitRows(); }
    });

    function relocateDisconnectWarningModal() {
        let modal = $('#connect-module-view').find('#connect-module-disconnect-warning-modal');
        if (! modal.length) { return; }

        modal.appendTo('body');

        modal.on('hidden.bs.modal', function () {
            if ($('#offcanvas__connect_module').hasClass('open')) {
                $('body').addClass('modal-open');
            }
        });
    }

    function disconnectedModulesWithActiveStores() {
        let state = window.connectModuleState;
        if (!state || !state.initialModuleIds || !state.activeStoreModuleIds) { return []; }

        let selected = $('#connect_modules').find('option:selected').map(function () {
            return Number($(this).val());
        }).get();

        return state.initialModuleIds.filter(function (id) {
            return state.activeStoreModuleIds.indexOf(id) !== -1 && selected.indexOf(id) === -1;
        });
    }

    function disconnectedModulesWithStorefronts() {
        let state = window.connectModuleState;
        if (!state || !state.initialModuleIds || !state.builderStoreModuleIds) { return []; }

        let selected = $('#connect_modules').find('option:selected').map(function () {
            return Number($(this).val());
        }).get();

        return state.initialModuleIds.filter(function (id) {
            return state.builderStoreModuleIds.indexOf(id) !== -1 && selected.indexOf(id) === -1;
        });
    }

    function submitConnectModuleForm(form) {
        let submitBtn = form.find('button[type="submit"]');
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });
        $.post({
            url: form.attr('action'),
            data: new FormData(form.get(0)),
            cache: false,
            contentType: false,
            processData: false,
            beforeSend: function () { submitBtn.prop('disabled', true); },
            success: function (data) {
                if (data.errors) {
                    submitBtn.prop('disabled', false);
                    for (let i = 0; i < data.errors.length; i++) {
                        toastr.error(data.errors[i].message, { CloseButton: true, ProgressBar: true });
                    }
                    return;
                }
                toastr.success(data.success, { CloseButton: true, ProgressBar: true });

                if (data.setupGuide) {
                    closeConnectModuleDrawer();
                    sessionStorage.setItem('zoneSetupGuidePending', JSON.stringify(data.setupGuide));
                }
                setTimeout(function () { location.reload(); }, 1000);
            },
            error: function (xhr) {
                submitBtn.prop('disabled', false);
                let bag = xhr.responseJSON && xhr.responseJSON.errors;
                if (bag) {
                    $.each(bag, function (field, messages) {
                        toastr.error(messages[0], { CloseButton: true, ProgressBar: true });
                    });
                }
            }
        });
    }

    let pendingConnectModuleForm = null;

    $(document).on('submit', '#connect-module-form', function (e) {
        e.preventDefault();
        let form = $(this);

        let losesStorefronts = disconnectedModulesWithStorefronts().length > 0;

        if (disconnectedModulesWithActiveStores().length > 0 || losesStorefronts) {
            $('#connect-module-builder-warning').toggleClass('d-none', !losesStorefronts);
            pendingConnectModuleForm = form;
            $('#connect-module-disconnect-warning-modal').modal('show');
            return;
        }

        submitConnectModuleForm(form);
    });

    $(document).on('click', '#connect-module-disconnect-warning-confirm', function () {
        $('#connect-module-disconnect-warning-modal').modal('hide');
        if (pendingConnectModuleForm) {
            submitConnectModuleForm(pendingConnectModuleForm);
            pendingConnectModuleForm = null;
        }
    });

    function closeConnectModuleDrawer() {
        $('#offcanvas__connect_module').removeClass('open');
        $('#offcanvasOverlay').removeClass('show');
        $('body').removeClass('modal-open');
        $('#connect-module-view').empty();
        let warning = $('body > #connect-module-disconnect-warning-modal');
        if (warning.hasClass('show')) {
            warning.one('hidden.bs.modal', function () { $(this).remove(); }).modal('hide');
        } else {
            warning.remove();
        }
        pendingConnectModuleForm = null;
    }

    $(document).on('click', '#offcanvas__connect_module .offcanvas-close, #offcanvasOverlay', closeConnectModuleDrawer);

    function showZoneSetupGuide(guide) {
        let zoneQuery = '?zone_id=' + encodeURIComponent(guide.zoneId);
        let actions = [];

        if (!guide.hasEta) {
            actions.push('<a class="btn btn--primary min-w-120px" href="{{ route('admin.business-settings.zone.eta-configuration.create') }}'
                + zoneQuery + '">' + @json(translate('messages.Setup ETA')) + '</a>');
        }
        if (!guide.hasRule) {
            actions.push('<a class="btn btn--primary min-w-120px" href="{{ route('admin.business-settings.zone.delivery-rule.create') }}'
                + zoneQuery + '">' + @json(translate('Create charge rules')) + '</a>');
        }

        $('#zone-setup-guide-title').text(guide.title);
        $('#zone-setup-guide-text').text(guide.text);
        $('#zone-setup-guide-actions').html(actions.join(''));
        $('#zone-setup-guide-modal').modal('show');
    }

    (function () {
        let pending = sessionStorage.getItem('zoneSetupGuidePending');
        if (!pending) { return; }

        sessionStorage.removeItem('zoneSetupGuidePending');

        try {
            showZoneSetupGuide(JSON.parse(pending));
        } catch (err) {}
    })();

    $(document).on('hidden.bs.modal', '#zone-setup-guide-modal', function () {
        location.reload();
    });

    function openZoneReadinessDialog(data, zoneId) {
        let title = data.title;
        let text = data.notice || data.prompt;
        let zoneQuery = '?zone_id=' + encodeURIComponent(zoneId);
        let missing = [];

        if (data.hasRule != 1) {
            missing.push('<li><a class="text-info text-underline" href="{{ route('admin.business-settings.zone.delivery-rule.create') }}'
                + zoneQuery + '">' + @json(translate('Add delivery charge setup')) + '</a></li>');
        }
        if (data.hasEta != 1) {
            missing.push('<li><a class="text-info text-underline" href="{{ route('admin.business-settings.zone.eta-configuration.create') }}'
                + zoneQuery + '">' + @json(translate('Add ETA configuration')) + '</a></li>');
        }

        $('#zone-readiness-title').text(title);
        $('#zone-readiness-text').text(text);
        $('#zone-readiness-list').html(missing.join(''));
        $('#zone-readiness-modal').modal('show');
    }

    $(document).on('click', '.zone-setup-warning__mark', function (e) {
        e.preventDefault();
        openZoneReadinessDialog($(this).data(), $(this).data('zone-id'));
    });

    const zoneStatusUrlTemplate = @json(route('admin.business-settings.zone.status', ['id' => '__ZONE__', 'status' => '__STATUS__']));
    const zoneReadinessUrlTemplate = @json(route('admin.business-settings.zone.readiness', ['id' => '__ZONE__']));

    function zoneStatusUrl(zoneId, status) {
        return zoneStatusUrlTemplate.replace('__ZONE__', encodeURIComponent(zoneId)).replace('__STATUS__', status);
    }

    function zoneReadinessUrl(zoneId) {
        return zoneReadinessUrlTemplate.replace('__ZONE__', encodeURIComponent(zoneId));
    }

    function confirmZoneStatus($input, titleKey, textKey, onConfirm) {
        Swal.fire({
            title: $input.data(titleKey),
            html: $input.data(textKey),
            type: 'warning',
            showCancelButton: true,
            cancelButtonColor: 'default',
            confirmButtonColor: '#FC6A57',
            cancelButtonText: @json(translate('messages.No')),
            confirmButtonText: @json(translate('messages.Yes')),
            reverseButtons: true
        }).then((result) => {
            if (result.value) {
                onConfirm();
            }
        });
    }

    let pendingZoneStatusUrl = null;

    $(document).on('click', '.zone-status-toggle', function (e) {
        e.preventDefault();

        const $input = $(this);
        const turningOn = $input.prop('checked');
        $input.prop('checked', !turningOn);

        const zoneId = $input.data('zone-id');

        if (!turningOn) {
            confirmZoneStatus($input, 'title-off', 'text-off', function () {
                window.location.href = zoneStatusUrl(zoneId, 0);
            });
            return;
        }

        $.get(zoneReadinessUrl(zoneId))
            .done(function (fresh) {
                if (fresh.status === 1) {
                    return;
                }

                if (!fresh.toggleEnabled) {
                    openZoneReadinessDialog(fresh, zoneId);
                    return;
                }

                if (fresh.requiresConfirmation) {
                    pendingZoneStatusUrl = zoneStatusUrl(zoneId, 1);
                    $('#zone-partial-title').text(fresh.partialTitle);
                    $('#zone-partial-text').text(fresh.partialPrompt);
                    $('#zone-partial-modules').text(fresh.unavailableModules);
                    $('#zone-partial-modal').modal('show');
                    return;
                }

                confirmZoneStatus($input, 'title-on', 'text-on', function () {
                    window.location.href = zoneStatusUrl(zoneId, 1);
                });
            })
            .fail(function () {
                window.location.href = zoneStatusUrl(zoneId, 1);
            });
    });

    $(document).on('click', '#zone-partial-confirm', function () {
        $('#zone-partial-modal').modal('hide');

        if (pendingZoneStatusUrl) {
            window.location.href = pendingZoneStatusUrl;
            pendingZoneStatusUrl = null;
        }
    });

    $('#zone-partial-modal').on('hidden.bs.modal', function () {
        pendingZoneStatusUrl = null;
    });
</script>
