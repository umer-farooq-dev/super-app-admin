{{--
    "Item Information" as three columns of label : value rows, following the Figma for the
    pharmacy item page. It replaced an `idt-specs` tile grid that auto-filled 190px cells: a row
    that came up short left grey filler cells, and one long value (manufacturer) stretched its
    whole row. Base price and unit are not repeated here -- the overview strip right above
    already carries them.

    Shown on the pharmacy request page and on the pharmacy item page, admin and vendor side, so
    the same item reads the same way wherever it is opened.

    A field with nothing in it keeps its N/A rather than being dropped: on a request, what the
    store did NOT fill in is part of what is being judged, and on the item page an empty row is
    how you see what is still missing.
--}}
@php
    $details = $item->pharmacy_item_details;
    $yesNo = fn ($flag) => $flag ? translate('messages.Yes') : translate('messages.No');

    $columns = [
        [
            translate('Main Category') => $mainCategory?->name,
            translate('Main Subcategory') => $subCategory?->name,
            translate('Strength') => $details?->strength,
            translate('Discount') => $item->discount > 0
                ? ($item->discount_type == 'percent'
                    ? rtrim(rtrim(number_format($item->discount, 2, '.', ''), '0'), '.').'%'
                    : \App\CentralLogics\Helpers::format_currency($item->discount))
                : translate('messages.No discount'),
        ],
        [
            translate('Suitable For') => $details?->common_condition?->name,
            translate('Medicine Form') => $details?->medicine_form?->name,
            translate('messages.Manufacturer') => $details?->manufacturer,
        ],
        array_merge([
            translate('Generic Name') => $item->generic->first()?->generic_name,
            translate('Basic Medicine') => $yesNo($details?->is_basic),
            translate('Prescription Required') => $yesNo($details?->is_prescription_required),
        ], $item->maximum_cart_quantity
            ? [translate('messages.Maximum cart quantity') => $item->maximum_cart_quantity]
            : []),
    ];
@endphp
<div class="card mb-3">
    <div class="idt-card__head">
        <h2 class="idt-card__title">{{ translate('Item Information') }}</h2>
    </div>

    <div class="idt-info">
        @foreach ($columns as $column)
            <dl class="idt-info__col">
                @foreach ($column as $label => $value)
                    <div class="idt-info__row">
                        <dt class="idt-info__label">{{ $label }}</dt>
                        <dd class="idt-info__value">{{ filled($value) ? $value : translate('N/A') }}</dd>
                    </div>
                @endforeach
            </dl>
        @endforeach
    </div>
</div>
