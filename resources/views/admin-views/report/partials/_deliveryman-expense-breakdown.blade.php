<div class="mdb-statuses mdb-statuses--fluid">
    @include('admin-views.report.partials._earning-share-tile', [
        'item' => ['label' => translate('Admin commission'), 'icon' => 'tio-briefcase-outlined', 'tone' => 'amber', 'key' => 'admin_commission'],
        'breakdown' => $summary['breakdown'] ?? [],
    ])
</div>
