@extends('layouts.vendor.app')

@section('title', translate('My category'))

@push('css_or_js')
    <link href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}" rel="stylesheet">
    <link href="{{ asset('public/assets/admin/css/view-pages/assign-items-drawer.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/assign-items-drawer.css')) }}" rel="stylesheet">
@endpush

@section('content')
    <div id="content-disable" class="content container-fluid">
        @include('partials._page-head', [
            'title' => translate('My category'),
            'icon' => asset('public/assets/admin/img/outline/category.svg'),
            'count' => count($categories) > 0 ? $categories->total() : null,
            'count_id' => 'itemCount',
        ])

        @if(count($categories) > 0)
            <div class="alert d-flex align-items-start gap-2 mb-3 py-2 px-3" role="alert"
                style="background-color: #FFF8E5; border: 1px solid #FFE6A8; border-radius: 8px;">
                <i class="tio-info mt-1" style="color: #F2A93B;"></i>
                <div class="fs-12 text-body">
                    {{ translate('Items must be assigned to a store category to appear on your store page. Skip to use the main category.') }}
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header py-2 border-0">
                <div class="search--button-wrapper">
                    @if(count($categories) > 0 || request()->filled('search'))
                        <form id="vendorStoreCategoryFilterForm" class="search-form mr-auto">
                            <div class="input-group input--group">
                                <input type="search" name="search" value="{{ request('search') }}" class="form-control"
                                    placeholder="{{ translate('messages.Search categories') }}"
                                    aria-label="{{ translate('messages.Search categories') }}">
                                <button type="submit" class="btn btn--primary"><i class="tio-search"></i></button>
                            </div>
                        </form>
                    @endif

                    <div class="d-flex flex-wrap align-items-center gap-2 ml-auto">
                        @if(count($categories) > 0)
                            <div class="hs-unfold">
                                <a class="js-hs-unfold-invoker btn btn-sm btn-white dropdown-toggle min-height-40"
                                    href="javascript:;"
                                    data-hs-unfold-options='{"target":"#storeCategoryExportDropdown","type":"css-animation"}'>
                                    <i class="tio-download-to mr-1 text-title"></i> {{ translate('messages.Export') }}
                                </a>
                                <div id="storeCategoryExportDropdown" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-sm-right">
                                    <span class="dropdown-header">{{ translate('messages.Download options') }}</span>
                                    <a class="dropdown-item" href="{{ route('vendor.store-category.export', array_merge(['type' => 'excel'], request()->query())) }}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin') }}/svg/components/excel.svg" alt="excel">
                                        Excel
                                    </a>
                                    <a class="dropdown-item" href="{{ route('vendor.store-category.export', array_merge(['type' => 'csv'], request()->query())) }}">
                                        <img class="avatar avatar-xss avatar-4by3 mr-2" src="{{ asset('public/assets/admin') }}/svg/components/placeholder-csv-format.svg" alt="csv">
                                        CSV
                                    </a>
                                </div>
                            </div>
                        @endif

                        <a href="javascript:void(0)" class="btn btn--primary h--40px offcanvas-trigger create-category-trigger"
                            data-target="#offcanvas__storeCategoryBtn" data-action="create">
                            <i class="tio-add-circle mr-1"></i> {{ translate('Add my category') }}
                        </a>
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                @if(count($categories) > 0)
                    <div class="table-responsive datatable-custom">
                        <table class="table table-borderless table-thead-bordered table-align-middle">
                            <thead class="thead-light">
                                <tr>
                                    <th class="w-30p">{{ translate('Category information') }}</th>
                                    <th class="col--numeric w-10p">{{ translate('messages.Items') }}</th>
                                    <th class="text-center w-15p">{{ translate('Priority level') }}</th>
                                    <th class="text-center w-10p">{{ translate('messages.Status') }}</th>
                                    <th class="text-center w-10p">{{ translate('messages.Action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($categories as $category)
                                    @php($items_count = (int) ($category->items_count ?? 0))
                                    <tr>
                                        <td>
                                            <div class="media-area d-flex gap-2 align-items-center">
                                                <div class="w-40px min-w-40 h--40pxpx rounded overflow-hidden border">
                                                    <img src="{{ $category['image_full_url'] }}" alt="{{ $category['name'] }}" class="w-100 rounded object-cover onerror-image"
                                                         data-onerror-image="{{ asset('public/assets/admin/img/100x100/2.jpg') }}">
                                                </div>
                                                <div>
                                                    <span class="fs-14 line--limit-2 text-title max-w-250 min-w-160">
                                                        {{ Str::limit($category['name'], 32, '...') }}
                                                    </span>
                                                    <p class="m-0 fs-12 text-muted">ID #{{ $category->id }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="col--numeric" data-order="{{ $items_count }}">
                                            <span class="{{ $items_count ? 'text-title font-semibold' : 'text-muted' }}"
                                                  title="{{ $items_count
                                                        ? translate('messages.Total items')
                                                        : translate('messages.No item filed under this category yet') }}">{{ $items_count }}</span>
                                        </td>
                                        <td>
                                            <form action="{{ route('vendor.store-category.priority', $category->id) }}" class="priority-form">
                                                <select name="priority" class="form-control form--control-select priority-select mx-auto {{ $category->priority == 0 ? 'text-title' : '' }} {{ $category->priority == 1 ? 'text-info' : '' }} {{ $category->priority == 2 ? 'text-success' : '' }}">
                                                    <option value="0" {{ $category->priority == 0 ? 'selected' : '' }}>{{ translate('messages.Normal') }}</option>
                                                    <option value="1" {{ $category->priority == 1 ? 'selected' : '' }}>{{ translate('messages.medium') }}</option>
                                                    <option value="2" {{ $category->priority == 2 ? 'selected' : '' }}>{{ translate('messages.High') }}</option>
                                                </select>
                                            </form>
                                        </td>
                                        <td class="text-center">
                                            <div class="status-toggle" data-status="{{ $category->status ? 1 : 0 }}">
                                                <label class="toggle-switch toggle-switch-sm" for="stocksCheckbox{{ $category->id }}">
                                                    <input type="checkbox"
                                                        data-url="{{ route('vendor.store-category.status', ['id' => $category->id, 'status' => $category->status ? 0 : 1]) }}"
                                                        class="toggle-switch-input redirect-url"
                                                        id="stocksCheckbox{{ $category->id }}"
                                                        {{ $category->status ? 'checked' : '' }}>
                                                    <span class="toggle-switch-label">
                                                        <span class="toggle-switch-indicator"></span>
                                                    </span>
                                                </label>
                                                <span class="status-toggle__text" aria-live="polite">
                                                    {{ $category->status ? translate('messages.Active') : translate('messages.Inactive') }}
                                                </span>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="btn--container justify-content-center">
                                                <a class="btn action-btn action-btn--open assign-items-trigger"
                                                    href="javascript:void(0)"
                                                    data-url="{{ route('vendor.store-category.items', $category->id) }}"
                                                    data-target="#offcanvas__assignItemsBtn"
                                                    title="{{ translate('Assign items') }}">
                                                    <i class="tio-add-circle-outlined"></i>
                                                </a>
                                                <a class="btn action-btn action-btn--edit offcanvas-trigger data-info-show"
                                                    href="javascript:void(0)"
                                                    data-id="{{ $category['id'] }}"
                                                    data-url="{{ route('vendor.store-category.edit', [$category['id']]) }}"
                                                    data-target="#offcanvas__storeCategoryBtn"
                                                    data-action="edit"
                                                    title="{{ translate('Edit my category') }}">
                                                    <i class="tio-edit"></i>
                                                </a>
                                                <a class="btn action-btn action-btn--delete form-alert"
                                                    href="javascript:"
                                                    data-id="store-category-{{ $category['id'] }}"
                                                    data-message="{{ translate('Want to delete this category?') }}"
                                                    title="{{ translate('Delete my category') }}">
                                                    <i class="tio-delete-outlined"></i>
                                                </a>
                                                <form action="{{ route('vendor.store-category.delete') }}" method="post" id="store-category-{{ $category['id'] }}">
                                                    @csrf @method('delete')
                                                    <input type="hidden" name="id" value="{{ $category['id'] }}">
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="my-category-empty p-4 p-md-5 text-center">
                        <img src="{{ asset('public/assets/admin/img/empty-my-category.svg') }}"
                            alt="{{ translate('No my category') }}"
                            class="mb-3" width="64" height="64">
                        <h5 class="mb-2 font-weight-bold">{{ translate('Add my store category') }}</h5>
                        <p class="text-muted mb-3 mx-auto" style="max-width: 560px;">
                            {{ translate('Organize your items with custom categories to make your menu easier for customers to browse.') }}
                        </p>
                        <div class="alert alert-warning d-inline-flex align-items-start gap-2 text-left mx-auto py-2 px-3 mb-0"
                            style="max-width: 640px; background-color: #FFF8E5; border: 1px solid #FFE6A8;" role="alert">
                            <i class="tio-info mt-1" style="color: #F2A93B;"></i>
                            <div class="fs-12 text-body">
                                {{ translate('Items must be assigned to a store category to appear on your store page. Skip to use the main category.') }}
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            @if(count($categories) > 0)
                <div class="card-footer page-area">
                    {!! $categories->withQueryString()->links() !!}
                </div>
            @endif
        </div>
    </div>

    <div id="offcanvas__storeCategoryBtn" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div id="data-view" class="h-100"></div>
    </div>

    <div id="offcanvas__assignItemsBtn" class="custom-offcanvas d-flex flex-column justify-content-between">
        <div id="assign-items-view" class="h-100"></div>
    </div>

    <div id="offcanvasOverlay" class="offcanvas-overlay"></div>
@endsection

@push('script_2')
    <script>
        "use strict";

        $(document).on('click', '.offcanvas-close, #offcanvasOverlay', function () {
            closeOffcanvas();
        });

        document.addEventListener('DOMContentLoaded', function () {
            $('#vendorPriorityFilterSelect').on('change', function () {
                $('#vendorStoreCategoryFilterForm').submit();
            });

            if (typeof initFileUpload === 'function') {
                initFileUpload();
            }
        });

        $(document).on('click', '.create-category-trigger', function () {
            fetch_data("{{ route('vendor.store-category.create') }}");
        });

        $(document).on('click', '.data-info-show', function () {
            fetch_data($(this).data('url'));
        });

        $(document).on('click', '#data-view form button[type="submit"]', function (e) {
            const $form = $(this).closest('form');
            const $defaultInput = $form.find('#default-form input[name="name[]"]');
            if ($defaultInput.length && !$defaultInput.val().trim()) {
                e.preventDefault();
                $form.find('.lang_link').removeClass('active');
                $form.find('#default-link').addClass('active');
                $form.find('.lang_form').addClass('d-none');
                $form.find('#default-form').removeClass('d-none');
                $defaultInput.trigger('focus');
                toastr.error("{{ translate('messages.Default name is required') }}");
            }
        });

        let offcanvasRequest = null;

        function closeOffcanvas() {
            if (offcanvasRequest) {
                offcanvasRequest.abort();
            }
            $('.custom-offcanvas').removeClass('open');
            $('#offcanvasOverlay').removeClass('show');
            $('#content-disable').removeClass('disabled');
            $('body').removeClass('modal-open');
        }

        function loadOffcanvas(view, url, target, onLoad) {
            const $view = $(view);

            if (offcanvasRequest) {
                offcanvasRequest.abort();
            }

            $view.attr('aria-busy', 'true').html(
                '<div class="d-flex align-items-center justify-content-center h-100"><span class="app-loader__spinner app-loader__spinner--sm"></span></div>'
            );
            $('.custom-offcanvas').not(target).removeClass('open');
            $(target).addClass('open');
            $('#offcanvasOverlay').addClass('show');
            $('#content-disable').addClass('disabled');
            $('body').addClass('modal-open');

            const request = $.get(url);
            offcanvasRequest = request;

            request.done(function (data) {
                $view.html(data.view);
                onLoad();
            }).fail(function (xhr, status) {
                if (status !== 'abort') {
                    closeOffcanvas();
                    toastr.error('{{ translate('Something went wrong') }}');
                }
            }).always(function () {
                if (offcanvasRequest === request) {
                    offcanvasRequest = null;
                    $view.removeAttr('aria-busy');
                }
            });
        }

        function fetch_data(url) {
            loadOffcanvas('#data-view', url, '#offcanvas__storeCategoryBtn', function () {
                if (typeof initFileUpload === 'function') initFileUpload();
                if (typeof checkPreExistingImages === 'function') checkPreExistingImages();
            });
        }

        $(document).on('click', '.assign-items-trigger', function () {
            fetchAssignItemsOffcanvas($(this).data('url'));
        });

        function fetchAssignItemsOffcanvas(url) {
            loadOffcanvas('#assign-items-view', url, '#offcanvas__assignItemsBtn', initAssignItemsHandlers);
        }

        let assignItemsSelectedIds = new Set();

        function syncAssignItemsDomToSet() {
            $('#assignItemsForm .assign-item-checkbox').each(function () {
                const id = String(this.value);
                if (this.disabled) {
                    assignItemsSelectedIds.add(id);
                    this.checked = true;
                    $(this).closest('.assign-item-row').addClass('is-selected');
                    return;
                }
                const shouldBeChecked = assignItemsSelectedIds.has(id);
                this.checked = shouldBeChecked;
                $(this).closest('.assign-item-row').toggleClass('is-selected', shouldBeChecked);
            });
        }

        function initAssignItemsHandlers() {
            const $form = $('#assignItemsForm');
            if (!$form.length) return;

            const $searchInput = $form.find('input[name="assign_search"]');
            const $listContainer = $('#assignItemsListContainer');
            const searchUrl = $form.data('search-url');
            let searchTimer = null;

            assignItemsSelectedIds = new Set();
            $form.find('.assign-item-checkbox:checked').each(function () {
                assignItemsSelectedIds.add(String(this.value));
            });
            updateAssignItemsSelectedCount();
            updateAssignItemsSaveState();

            const assignItemsLoaderHtml =
                '<div class="d-flex flex-column align-items-center justify-content-center text-muted py-5">' +
                    '<div class="spinner-border text-primary mb-2" role="status" aria-hidden="true"></div>' +
                    '<span class="fs-12">{{ translate('Searching') }}...</span>' +
                '</div>';

            $searchInput.off('input').on('input', function () {
                clearTimeout(searchTimer);
                const term = $(this).val().trim();

                if (term.length === 1) {
                    return;
                }

                searchTimer = setTimeout(function () {
                    $.ajax({
                        url: searchUrl,
                        type: 'get',
                        data: { search: term },
                        beforeSend: function () {
                            $listContainer.html(assignItemsLoaderHtml);
                        },
                        success: function (data) {
                            $listContainer.html(data.view);
                            syncAssignItemsDomToSet();
                            updateAssignItemsSelectedCount();
                            updateAssignItemsSaveState();
                        }
                    });
                }, 300);
            });

            $form.off('change', '.assign-item-checkbox').on('change', '.assign-item-checkbox', function () {
                const id = String(this.value);
                if (this.checked) {
                    assignItemsSelectedIds.add(id);
                } else {
                    assignItemsSelectedIds.delete(id);
                }
                $(this).closest('.assign-item-row').toggleClass('is-selected', this.checked);
                updateAssignItemsSelectedCount();
            });

            $form.off('change', '#assignItemsSelectAll').on('change', '#assignItemsSelectAll', function () {
                const checked = this.checked;
                $form.find('.assign-item-checkbox:not(:disabled)').each(function () {
                    const id = String(this.value);
                    this.checked = checked;
                    if (checked) {
                        assignItemsSelectedIds.add(id);
                    } else {
                        assignItemsSelectedIds.delete(id);
                    }
                    $(this).closest('.assign-item-row').toggleClass('is-selected', checked);
                });
                updateAssignItemsSelectedCount();
            });

            $form.find('.reset-assign-btn').off('click').on('click', function () {
                $form.find('.assign-item-checkbox:not(:disabled)').each(function () {
                    assignItemsSelectedIds.delete(String(this.value));
                    this.checked = false;
                    $(this).closest('.assign-item-row').removeClass('is-selected');
                });
                updateAssignItemsSelectedCount();

                if ($searchInput.val() !== '') {
                    $searchInput.val('').trigger('input');
                } else {
                    updateAssignItemsSaveState();
                }
            });

            $form.off('submit').on('submit', function (e) {
                e.preventDefault();
                const $submitBtn = $form.find('button[type="submit"]');
                $submitBtn.prop('disabled', true);

                const formData = new FormData();
                formData.append('_token', $form.find('input[name="_token"]').val());
                assignItemsSelectedIds.forEach(function (id) {
                    formData.append('item_ids[]', id);
                });

                $.ajax({
                    url: $form.attr('action'),
                    type: 'post',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function (response) {
                        if (response && response.success) {
                            toastr.success(response.message || '{{ translate('Items assigned successfully') }}');
                            $('.custom-offcanvas').removeClass('open');
                            $('#offcanvasOverlay').removeClass('show');
                            $('#content-disable').removeClass('disabled');
                            setTimeout(function () { location.reload(); }, 600);
                        } else {
                            toastr.error((response && response.message) || '{{ translate('Something went wrong') }}');
                            $submitBtn.prop('disabled', false);
                        }
                    },
                    error: function (xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) || '{{ translate('Something went wrong') }}';
                        toastr.error(msg);
                        $submitBtn.prop('disabled', false);
                    }
                });
            });
        }

        function updateAssignItemsSelectedCount() {
            $('#assignItemsSelectedCount').text(assignItemsSelectedIds.size);
            syncAssignItemsSelectAll();
        }

        function syncAssignItemsSelectAll() {
            const $selectable = $('#assignItemsListContainer .assign-item-checkbox:not(:disabled)');
            const checkedCount = $selectable.filter(':checked').length;
            const selectAll = document.getElementById('assignItemsSelectAll');
            if (!selectAll) return;
            $(selectAll).closest('.aid__select-all').toggleClass('is-hidden', $selectable.length === 0);
            selectAll.checked = $selectable.length > 0 && checkedCount === $selectable.length;
            selectAll.indeterminate = checkedCount > 0 && checkedCount < $selectable.length;
        }

        function updateAssignItemsSaveState() {
            const isEmpty = $('#assignItemsListContainer').find('.assign-item-row').length === 0;
            $('#assignItemsForm').find('button[type="submit"]').prop('disabled', isEmpty);
        }

        document.addEventListener('DOMContentLoaded', function () {
            const params = new URLSearchParams(window.location.search);
            const newId = params.get('assign_items');
            if (newId) {
                const url = "{{ url('vendor-panel/store-category/items') }}/" + newId;
                fetchAssignItemsOffcanvas(url);

                params.delete('assign_items');
                const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
                window.history.replaceState({}, document.title, cleanUrl);
            }
        });
    </script>
@endpush
