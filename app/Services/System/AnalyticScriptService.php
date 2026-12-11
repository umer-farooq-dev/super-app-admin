<?php

namespace App\Services\System;

use App\Models\AnalyticScript;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;

class AnalyticScriptService extends BaseService
{
    public function getActiveList(
        array $paginate = []
    ): LengthAwarePaginator {
        return AnalyticScript::where('is_active', 1)
            ->select('type', 'script_id')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function listForSetup()
    {
        return AnalyticScript::select(['id', 'type', 'script_id','is_active'])->get();
    }

    public function firstOrNewByType($type)
    {
        return AnalyticScript::where('type',$type)->firstOrNew();
    }

    public function findByType($type)
    {
        return AnalyticScript::where('type',$type)->first();
    }

    /** The marketing tools the setup and test screens list: what to show for each, not what is saved. */
    public function toolCatalog(): array
    {
        return [
            [
                'key' => 'google_analytics',
                'group' => 'analytics',
                'title' => 'Google Analytics',
                'summary' => 'Traffic, sessions and conversion reporting for your storefront.',
                'label' => 'Measurement ID',
                'placeholder' => 'G-XXXXXXXXXX',
                'hint' => 'Google Analytics → Admin → Data streams → your web stream.',
                'modal' => 'modalForGoogleAnalytics',
                'icon' => 'google.svg',
            ],
            [
                'key' => 'google_tag_manager',
                'group' => 'analytics',
                'title' => 'Google Tag Manager',
                'summary' => 'One container to load and manage your other marketing tags.',
                'label' => 'Container ID',
                'placeholder' => 'GTM-XXXXXXX',
                'hint' => 'Shown beside the workspace name at the top of your GTM container.',
                'modal' => 'modalForGoogleTagManager',
                'icon' => 'google.svg',
            ],
            [
                'key' => 'linkedin_insight',
                'group' => 'pixel',
                'title' => 'LinkedIn Insight Tag',
                'summary' => 'Conversion tracking and retargeting for LinkedIn ads.',
                'label' => 'Partner ID',
                'placeholder' => '1234567',
                'hint' => 'LinkedIn Campaign Manager → Analytics → Insight tag.',
                'modal' => 'modalForLinkedInInsight',
                'icon' => 'linkedin.svg',
            ],
            [
                'key' => 'meta_pixel',
                'group' => 'pixel',
                'title' => 'Meta Pixel',
                'summary' => 'Conversion tracking and retargeting for Facebook and Instagram ads.',
                'label' => 'Pixel ID',
                'placeholder' => '123456789012345',
                'hint' => 'Meta Events Manager → Data sources → your pixel.',
                'modal' => 'modalForFacebookMeta',
                'icon' => 'facebook.svg',
            ],
            [
                'key' => 'pinterest_tag',
                'group' => 'pixel',
                'title' => 'Pinterest Pixel',
                'summary' => 'Conversion tracking and retargeting for Pinterest ads.',
                'label' => 'Tag ID',
                'placeholder' => '2612345678901',
                'hint' => 'Pinterest Ads → Conversions → Pinterest tag.',
                'modal' => 'modalForPinterestPixel',
                'icon' => 'pinterest.svg',
            ],
            [
                'key' => 'snapchat_tag',
                'group' => 'pixel',
                'title' => 'Snapchat Pixel',
                'summary' => 'Conversion tracking and retargeting for Snapchat ads.',
                'label' => 'Pixel ID',
                'placeholder' => '00000000-0000-0000-0000-000000000000',
                'hint' => 'Snapchat Ads Manager → Events Manager → your pixel.',
                'modal' => 'modalForSnapchatPixel',
                'icon' => 'snapchat.svg',
            ],
            [
                'key' => 'tiktok_tag',
                'group' => 'pixel',
                'title' => 'TikTok Pixel',
                'summary' => 'Conversion tracking and retargeting for TikTok ads.',
                'label' => 'Pixel ID',
                'placeholder' => 'C4XXXXXXXXXXXXXXXXXX',
                'hint' => 'TikTok Ads Manager → Assets → Events → Web events.',
                'modal' => 'modalForTikTokPixel',
                'icon' => 'tiktok.svg',
            ],
            [
                'key' => 'twitter_tag',
                'group' => 'pixel',
                'title' => 'X (Twitter) Pixel',
                'summary' => 'Conversion tracking and retargeting for X ads.',
                'label' => 'Pixel ID',
                'placeholder' => 'oXXXXX',
                'hint' => 'X Ads → Tools → Events manager → your pixel.',
                'modal' => 'modalForTwitterPixel',
                'icon' => 'twitter.svg',
            ],
        ];
    }
}
