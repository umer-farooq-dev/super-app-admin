<div class="card mb-3">
    <div class="card-body">
        <div>
        @foreach (['ongoing' => translate('Ongoing'), 'completed' => translate('Completed'), 'upcoming' => translate('Upcoming'), 'canceled' => translate('Canceled')] as $group => $label)
            <h5 class="mb-3">{{ $label }} <span class="badge badge-soft-dark">{{ $groups[$group]->count() }}</span></h5>
            <div class="mb-4 d-flex flex-column gap-3">
                @forelse ($groups[$group] as $delivery)
                    <div class="bg-light rounded p-3 d-flex flex-wrap justify-content-between align-items-start gap-3">
                        <div>
                            <h6 class="mb-2">{{ translate('Order ID') }} #{{ $delivery->display_id }}
                                <span class="badge {{ $statusBadge[$delivery->order_status] ?? 'badge-soft-dark' }} ml-1">{{ $statusLabels[$delivery->order_status] ?? $delivery->order_status }}</span>
                                @if ($delivery->isRepeatOverdue())
                                    <span class="badge badge-soft-danger ml-1">{{ translate('Overdue') }}</span>
                                @endif
                            </h6>
                            <p class="fs-12 mb-0">{{ $dates[$delivery->id]->format('d M Y h:i a') }}</p>
                            @if ($delivery->delivery_man)
                                <p class="fs-12 mb-0 mt-1 text-muted">{{ translate('Assigned to') }} <span class="text-primary">{{ $delivery->delivery_man->f_name }} {{ $delivery->delivery_man->l_name }}</span></p>
                            @endif
                            @if ($locked[$delivery->id] && $group !== 'canceled')
                                <p class="fs-12 mb-0 mt-1">{{ translate('Waiting for the earlier order of this series') }}</p>
                            @endif
                        </div>
                        <div class="d-flex gap-2">
                            @if ($group === 'upcoming' && $parentStatus !== 'pending')
                                <div class="hs-unfold">
                                    <a class="js-hs-unfold-invoker btn btn-icon btn-sm btn-ghost-secondary rounded-circle" href="javascript:;"
                                        data-hs-unfold-options='{"target": "#repeatLogActions{{ $delivery->id }}","type": "css-animation"}'
                                        title="{{ translate('messages.actions') }}">
                                        <i class="tio-more-vertical"></i>
                                    </a>
                                    <div id="repeatLogActions{{ $delivery->id }}" class="hs-unfold-content dropdown-unfold dropdown-menu dropdown-menu-right">
                                        <a class="dropdown-item" href="{{ route($routes['details'], ['id' => $delivery->id]) }}">
                                            <i class="tio-visible mr-2"></i>{{ translate('messages.View') }}
                                        </a>
                                        @if (! $delivery->delivery_man_id && isset($rescheduleBounds[$delivery->id]))
                                            <button type="button" class="dropdown-item reschedule-delivery-btn"
                                                data-url="{{ route($routes['reschedule'], ['id' => $delivery->id]) }}"
                                                data-label="{{ $delivery->display_id }}"
                                                data-schedule="{{ $dates[$delivery->id]->format('Y-m-d\TH:i') }}"
                                                data-min="{{ $rescheduleBounds[$delivery->id]['min'] }}"
                                                data-max="{{ $rescheduleBounds[$delivery->id]['max'] }}">
                                                <i class="tio-calendar mr-2"></i>{{ translate('messages.Reschedule') }}
                                            </button>
                                        @endif
                                        <a class="dropdown-item" href="{{ route($routes['invoice'], ['id' => $delivery->id]) }}" target="_blank" rel="noopener">
                                            <i class="tio-download-to mr-2"></i>{{ translate('Download invoice') }}
                                        </a>
                                        @if (in_array($delivery->order_status, $cancelable, true) && ! $cancelLocked[$delivery->id])
                                            <button type="button" class="dropdown-item cancel-delivery-btn" data-id="{{ $delivery->id }}" data-label="{{ $delivery->display_id }}">
                                                <i class="tio-clear-circle mr-2"></i>{{ translate('messages.Cancel') }}
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <a class="btn action-btn btn-outline-primary" href="{{ route($routes['details'], ['id' => $delivery->id]) }}" title="{{ translate('View') }}"><i class="tio-visible"></i></a>
                                <a class="btn action-btn btn-outline-success" href="{{ route($routes['invoice'], ['id' => $delivery->id]) }}" target="_blank" rel="noopener" title="{{ translate('Download invoice') }}"><i class="tio-download-to"></i></a>
                                @if (in_array($delivery->order_status, $cancelable, true) && ! $cancelLocked[$delivery->id])
                                    <button type="button" class="btn action-btn btn-outline-danger cancel-delivery-btn" data-id="{{ $delivery->id }}" data-label="{{ $delivery->display_id }}" title="{{ translate('Cancel') }}"><i class="tio-clear-circle"></i></button>
                                @endif
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-muted fs-12">{{ translate('No order in this stage') }}</p>
                @endforelse
            </div>
        @endforeach
        </div>
    </div>
</div>
