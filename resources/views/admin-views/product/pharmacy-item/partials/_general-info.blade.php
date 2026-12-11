@foreach ([
    translate('Strength') => $item->pharmacy_item_details?->strength,
    translate('Generic Name') => $item->generic->first()?->generic_name,
    translate('messages.Manufacturer') => $item->pharmacy_item_details?->manufacturer,
] as $label => $value)
    <div title="{{ $value }}">{{ $label }} : {{ $value ? \Illuminate\Support\Str::limit($value, 28) : translate('N/A') }}</div>
@endforeach
