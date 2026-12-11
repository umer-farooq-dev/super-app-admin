@php($share = (float) ($breakdown[$item['key'] . '_percentage'] ?? 0))
<div class="mdb-status mdb-tone--{{ $item['tone'] }}">
    <span class="mdb-status__row">
        <span class="mdb-status__icon"><i class="{{ $item['icon'] }}"></i></span>
        {{-- Clamped to two lines, which still fit beside the 36px icon: a third line (a long
             package name on the subscription overview) pushed this tile's amount below its
             neighbours'. --}}
        <span class="mdb-status__label">
            <span class="line--limit-2" title="{{ $item['label'] }}">{{ $item['label'] }}
                @isset($item['hint'])
                    <i class="tio-info-outined text-muted" tabindex="0" data-toggle="tooltip" data-placement="top" title="{{ $item['hint'] }}"></i>
                @endisset
            </span>
        </span>
    </span>
    <span class="mdb-status__amount">{{ \App\CentralLogics\Helpers::format_currency($breakdown[$item['key']] ?? 0) }}</span>
    <span class="mdb-status__row">
        <span class="mdb-status__bar flex-grow-1"><span style="width: {{ min(100, max(0, $share)) }}%"></span></span>
        <span class="mdb-status__share">{{ $breakdown[$item['key'] . '_percentage'] ?? 0 }}% {{ translate('Of total') }}</span>
    </span>
</div>
