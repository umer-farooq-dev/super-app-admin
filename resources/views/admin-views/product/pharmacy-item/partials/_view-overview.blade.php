<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex flex-wrap flex-md-nowrap gap-4">
            <div class="flex-shrink-0 w-100 max-w-320 idt-hero__media">
                @include('partials._product-media-slider', ['product' => $item])
            </div>
            <div class="flex-grow-1 min-w-0">
                @if ($languages)
                    <ul class="nav nav-tabs mb-3 border-0">
                        <li class="nav-item">
                            <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('messages.Default') }}</a>
                        </li>
                        @foreach ($languages as $language)
                            <li class="nav-item">
                                <a class="nav-link lang_link" href="#" id="{{ $language['code'] }}-link">{{ $language['label'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @foreach (array_merge([['code' => 'default']], $languages) as $language)
                    <div class="lang_form {{ $loop->first ? '' : 'd-none' }}" id="{{ $language['code'] }}-form">
                        <h3 class="text-title mb-2">{{ $loop->first ? $item->getRawOriginal('name') : ($translated[$language['code']]['name'] ?? $item->getRawOriginal('name')) }}</h3>
                        <p class="text-muted mb-3">{{ $loop->first ? $item->getRawOriginal('short_description') : ($translated[$language['code']]['short_description'] ?? $item->getRawOriginal('short_description')) }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="card-footer bg-white">
        <div class="row g-3">
            @foreach ([
                translate('Base Price') => \App\CentralLogics\Helpers::format_currency($item->price),
                translate('Unit') => $item->unit?->unit ?? translate('N/A'),
                translate('Unit Value') => $item->pharmacy_item_details?->unit_value ?? translate('N/A'),
                translate('messages.Created At') => \App\CentralLogics\Helpers::time_date_format($item->created_at),
                translate('Main Item Last Modified') => \App\CentralLogics\Helpers::time_date_format($item->updated_at),
            ] as $label => $value)
                <div class="col-6 col-md">
                    <span class="d-block text-muted font-size-sm">{{ $label }}</span>
                    <span class="d-block text-title font-weight-bold">{{ $value }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>
