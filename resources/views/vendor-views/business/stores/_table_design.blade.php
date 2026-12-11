{{--
    Table geometry for the Business-level store tables, measured off the design frames
    (Figma: store list 28626:10725, requested list 28626:10353).

    Scoped to the page that includes it, never global: `.action-btn`, the table cell padding and
    `.img--60` are platform-wide classes used by ~175 views, so widening them here would resize
    every table in the admin and vendor panels.

    Both design tables share the same chrome — header row 55, body row 64, 40px store logo, 25px
    action buttons 12px apart, 280x35 search — and differ only in their columns, which the caller
    passes in.

    @param string $scope    id of the page wrapper, e.g. "business-store-list"
    @param array  $columns  column widths in order, summing to $minWidth
    @param int    $minWidth the design's table width; the floor, not a fixed size — below it the
                            wrapper scrolls, above it fixed layout shares the slack out in the
                            design's proportions
--}}
<style>
    #{{ $scope }} .table.card-table {
        table-layout: fixed;
        width: 100%;
        min-width: {{ $minWidth }}px;
    }

    /* Each column is the design's content width plus the 20px gutter that follows it, so a cell
       carries that gutter as its right padding and no left padding. The first cell carries the
       table's own 20px inset. */
    #{{ $scope }} .table.card-table thead th,
    #{{ $scope }} .table.card-table tbody td {
        padding-left: 0;
        padding-right: 20px;
    }

    #{{ $scope }} .table.card-table thead th:first-child,
    #{{ $scope }} .table.card-table tbody td:first-child {
        padding-left: 20px;
    }

    @foreach($columns as $i => $width)
        #{{ $scope }} .table.card-table th:nth-child({{ $i + 1 }}) { width: {{ $width }}px; }
    @endforeach

    #{{ $scope }} .table.card-table thead th {
        padding-top: 17.5px;
        padding-bottom: 17.5px;
        line-height: 20px;
    }

    #{{ $scope }} .table.card-table tbody td {
        padding-top: 12px;
        padding-bottom: 12px;
    }

    #{{ $scope }} .table-rest-info .img--60 {
        width: 40px;
        height: 40px;
        min-width: 40px;
    }

    #{{ $scope }} .table-rest-info {
        gap: 8px;
        line-height: 1.25;
    }

    #{{ $scope }} .table.card-table .action-btn {
        width: 25px;
        height: 25px;
        border-radius: 7px;
    }

    #{{ $scope }} td .btn--container {
        gap: 12px;
    }

    /* The name and its verified badge on one line: the name clips, the badge always shows. */
    #{{ $scope }} .table-rest-info .info > .store-name-row {
        display: flex;
        align-items: center;
        gap: 4px;
    }

    #{{ $scope }} .store-name-row .tio-verified {
        flex-shrink: 0;
    }

    /* Fixed layout cannot grow for a long value, so the free-text cells clip instead. */
    #{{ $scope }} .table.card-table tbody td .text--title,
    #{{ $scope }} .table-rest-info .info > * {
        display: block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /*
       `.search--button-wrapper` is a negative-gutter helper: style.css gives it `margin: 0 -7px`
       and its children `margin: 7px`. That pulls the card header 7px past both edges of its own
       card, so the header strip and the search button overhang the card below them.

       The design has no overhang — the title row sits inside the card's 20px inset, flush with the
       table under it. So the gutter is cancelled here and the inset set explicitly.
    */
    #{{ $scope }} .card > .card-header.search--button-wrapper {
        margin-left: 0 !important;
        margin-right: 0 !important;
        padding: 20px;
    }

    #{{ $scope }} .card > .card-header.search--button-wrapper > * {
        margin-left: 0 !important;
        margin-right: 0 !important;
    }

    #{{ $scope }} .search--button-wrapper form,
    #{{ $scope }} .search--button-wrapper .input-group {
        width: 280px;
        max-width: 100%;
    }

    #{{ $scope }} .search--button-wrapper .form-control,
    #{{ $scope }} .search--button-wrapper .btn {
        height: 35px;
    }

    /* style.css gives `.btn--*` 12px top and bottom padding, which with a 17px line is 41px.
       Squeezed to 35px, the label sits 3px low; centre it instead. */
    #{{ $scope }} .search--button-wrapper .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 4px;
        padding-top: 0;
        padding-bottom: 0;
    }
</style>
