<?php

namespace Modules\Monetization\Entities;

use Illuminate\Database\Eloquent\Model;

class SponsoredVideoAd extends Model
{
    protected $fillable = [
        'advertiser_id',
        'title',
        'video_url',
        'target_city',
        'target_language',
        'budget_xof',
        'impressions_count',
        'clicks_count',
        'approval_status',
        'status',
    ];

    protected $casts = [
        'budget_xof' => 'float',
        'impressions_count' => 'integer',
        'clicks_count' => 'integer',
    ];
}
