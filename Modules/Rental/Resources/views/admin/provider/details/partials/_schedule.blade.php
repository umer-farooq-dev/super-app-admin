{{--
    A rental provider's opening hours as one row of time chips per day (Figma: Release Content
    28792:8904), the same markup as the vendor common-hours list (vendor-management/_schedule).
    Re-rendered over ajax by admin.store.add-schedule / remove-schedule, so the handlers in
    provider-setting.js are delegated: .delete-schedule removes a slot, "Add hours" opens #exampleModal.
--}}
@php($byDay = $store->schedules->groupBy('day'))
@php($weekStart = now()->startOfWeek(\Carbon\CarbonInterface::SUNDAY))
<div class="d-flex flex-column">
    @foreach ([1, 2, 3, 4, 5, 6, 0] as $day)
        @php($dayName = $weekStart->copy()->addDays($day)->translatedFormat('l'))
        <div class="d-flex flex-wrap align-items-center gap-2 py-3 {{ $loop->last ? '' : 'border-bottom' }}">
            <span class="font-semibold text-title" style="min-width: 176px;">
                {{ $dayName }}
                @if (now()->dayOfWeek === $day)
                    <span class="badge badge-soft-success ml-1">{{ translate('Today') }}</span>
                @endif
            </span>
            <div class="d-flex flex-wrap gap-2 flex-grow-1">
                @forelse ($byDay->get($day, collect()) as $slot)
                    <span class="d-inline-flex align-items-center gap-1 border rounded-pill px-3 py-1 fs-13">
                        <i class="tio-time text--primary"></i>
                        {{ date(config('timeformat'), strtotime($slot->opening_time)) }} – {{ date(config('timeformat'), strtotime($slot->closing_time)) }}
                        <a href="javascript:" class="text-muted ml-1 delete-schedule" title="{{ translate('messages.Delete') }}"
                           data-url="{{ route('admin.store.remove-schedule', ['store_schedule' => $slot->id]) }}">&times;</a>
                    </span>
                @empty
                    <span class="text-muted fs-13">{{ translate('Closed') }}</span>
                @endforelse
            </div>
            <a href="javascript:" class="btn btn-sm btn--reset" data-toggle="modal" data-target="#exampleModal" data-dayid="{{ $day }}" data-day="{{ $dayName }}">
                <i class="tio-add"></i> {{ translate('Add hours') }}
            </a>
        </div>
    @endforeach
</div>
