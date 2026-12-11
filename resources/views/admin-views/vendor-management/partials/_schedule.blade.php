@php($byDay = collect($slots)->groupBy('day'))
@php($weekStart = now()->startOfWeek(\Carbon\CarbonInterface::SUNDAY))
<div class="week-hours">
    @foreach([1, 2, 3, 4, 5, 6, 0] as $day)
        @php($dayName = $weekStart->copy()->addDays($day)->translatedFormat('l'))
        @php($isToday = now()->dayOfWeek === $day)
        <div class="week-hours__row {{ $isToday ? 'is-today' : '' }}">
            <div class="week-hours__day">
                <span>{{ $dayName }}</span>
                @if($isToday)
                    <span class="week-hours__today">{{ translate('Today') }}</span>
                @endif
            </div>
            <div class="week-hours__slots">
                @forelse($byDay->get($day, collect()) as $slot)
                    <span class="week-hours__slot">
                        <i class="tio-time"></i>
                        <span>{{ date(config('timeformat'), strtotime($slot->opening_time)) }} – {{ date(config('timeformat'), strtotime($slot->closing_time)) }}</span>
                        @if($removeRoute)
                            <button type="button" class="week-hours__remove js-remove-slot" data-url="{{ route($removeRoute, [($removeParam ?? 'slot') => $slot->id]) }}"
                                    title="{{ translate('messages.Delete') }}" aria-label="{{ translate('messages.Delete') }}">
                                <i class="tio-clear"></i>
                            </button>
                        @endif
                    </span>
                @empty
                    <span class="week-hours__closed">{{ translate('Closed') }}</span>
                @endforelse
            </div>
            @if($addable)
                <button type="button" class="btn btn-sm btn--primary-light week-hours__add js-add-slot" data-day="{{ $day }}" data-day-name="{{ $dayName }}">
                    <i class="tio-add"></i> {{ translate('Add hours') }}
                </button>
            @endif
        </div>
    @endforeach
</div>
