{{-- The item's full description, language-tabbed. Split out of `_view-information` so the
     request page can show it beside its own specs grid without carrying that partial's
     label-colon-value block as well. --}}
<div class="card mb-3">
    <div class="card-header bg-light border-0">
        <h5 class="card-title mb-0">{{ translate('Item Description') }}</h5>
    </div>
    <div class="card-body">
        @if ($languages)
            <ul class="nav nav-tabs mb-3 border-0">
                <li class="nav-item">
                    <a class="nav-link lang_link active" href="#" id="default-link_desc">{{ translate('messages.Default') }}</a>
                </li>
                @foreach ($languages as $language)
                    <li class="nav-item">
                        <a class="nav-link lang_link" href="#" id="{{ $language['code'] }}-link_desc">{{ $language['label'] }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
        @foreach (array_merge([['code' => 'default']], $languages) as $language)
            <div class="lang_form {{ $loop->first ? '' : 'd-none' }}" id="{{ $language['code'] }}-form_desc">
                <div class="idt-hero__desc idt-hero__desc--clamped text-dark">{!! $descriptions[$language['code']] ?? '' !!}</div>
                <button type="button" class="btn btn-link p-0 font-weight-semibold idt-hero__desc-toggle" data-more="{{ translate('See More') }}" data-less="{{ translate('See Less') }}">{{ translate('See More') }}</button>
            </div>
        @endforeach
    </div>
</div>
