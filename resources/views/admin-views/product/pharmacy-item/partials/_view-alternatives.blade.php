<div class="card mb-3">
    <div class="card-header bg-light border-0">
        <h5 class="card-title mb-0">{{ translate('Alternative Medicine') }} ({{ $item->alternatives->count() }})</h5>
    </div>
    <div class="card-body">
        @if ($item->alternatives->isEmpty())
            <p class="text-muted mb-0">{{ translate('messages.No alternative medicine added yet.') }}</p>
        @else
            <div class="position-relative idt-alt">
                <div class="d-flex overflow-auto mx-n2 pb-2 idt-alt__track" id="pharmacy-alternative-track">
                    @foreach ($item->alternatives as $alternative)
                        <div class="col-10 col-md-4 px-2 flex-shrink-0 idt-alt__slide">
                            <a href="{{ ($linkAlternatives ?? true) ? route('admin.item.view', [$alternative->id]) : 'javascript:' }}" class="d-flex align-items-center gap-3 border rounded p-3 h-100 text-reset">
                                <span class="text-title font-weight-semibold">{{ $loop->iteration }}.</span>
                                <img class="avatar avatar-lg rounded border onerror-image" src="{{ $alternative->image_full_url }}"
                                    data-onerror-image="{{ asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="">
                                <span class="min-w-0">
                                    <span class="d-block text-title line--limit-1" title="{{ $alternative->name }}">{{ $alternative->name }}</span>
                                    <small class="d-block text-muted line--limit-1">{{ $alternative->short_description }}</small>
                                    <span class="d-block text-title font-weight-bold font-size-sm">{{ \App\CentralLogics\Helpers::format_currency($alternative->price) }}</span>
                                </span>
                            </a>
                        </div>
                    @endforeach
                </div>
                {{-- Both arrows are always rendered; the script hides whichever has nowhere to go,
                     so they also appear on a phone, where two cards already overflow. --}}
                @if ($item->alternatives->count() > 1)
                    <button type="button" class="btn btn-white rounded-circle shadow idt-alt__nav idt-alt__nav--prev pharmacy-alternative-scroll"
                            data-direction="-1" aria-label="{{ translate('messages.Previous') }}" hidden>
                        <i class="tio-chevron-left"></i>
                    </button>
                    <button type="button" class="btn btn-white rounded-circle shadow idt-alt__nav idt-alt__nav--next pharmacy-alternative-scroll"
                            data-direction="1" aria-label="{{ translate('messages.Next') }}" hidden>
                        <i class="tio-chevron-right"></i>
                    </button>
                @endif
            </div>
        @endif
    </div>
</div>
