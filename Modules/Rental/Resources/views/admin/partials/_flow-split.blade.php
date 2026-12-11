{{-- Driver driven / self driven counts under a trip statistic (same markup as the ride-share dashboard's split). --}}
<span class="mdb-status__split">
    <span class="mdb-status__split-item">
        <span class="mdb-status__split-label">{{ translate('Driver driven') }}</span>
        <span class="mdb-status__split-value">{{ number_format($split['driver'] ?? 0) }}</span>
    </span>
    <span class="mdb-status__split-item">
        <span class="mdb-status__split-label">{{ translate('Self driven') }}</span>
        <span class="mdb-status__split-value">{{ number_format($split['self'] ?? 0) }}</span>
    </span>
</span>
