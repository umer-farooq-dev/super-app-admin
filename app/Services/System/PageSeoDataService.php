<?php

namespace App\Services\System;

use App\Models\PageSeoData;
use App\Services\BaseService;

class PageSeoDataService extends BaseService
{
    public function findForPage(?string $pageName): ?array
    {
        if (! $pageName || ! in_array($pageName, $this->pageList())) {
            return null;
        }

        $page = PageSeoData::where('status', 1)->where('page_name', $pageName)
            ->select(['id', 'title', 'description', 'image', 'meta_data'])
            ->first();

        return $page ? [
            'title' => $page->title,
            'description' => $page->description,
            'image_full_url' => $page->image_full_url,
            'meta_data' => $page->meta_data ?? [],
        ] : null;
    }

    /** One page's SEO row for the edit screen. */
    public function panelFindByPage(string $pageName): ?PageSeoData
    {
        return PageSeoData::where('page_name', $pageName)->first();
    }

    /** The rows behind the SEO index, keyed by page name. */
    public function panelRowsForPages(array $pages): mixed
    {
        return PageSeoData::whereIn('page_name', $pages)
            ->withStorage()
            ->select(['id', 'page_name', 'title', 'description', 'image', 'meta_data', 'updated_at'])
            ->get()
            ->keyBy('page_name');
    }

    /** The row the SEO form is about to write, created in memory if absent. */
    public function panelRowForWrite(string $pageName): PageSeoData
    {
        return PageSeoData::firstOrNew(['page_name' => $pageName]);
    }

    /**
     * The pages that have an SEO row, in the order the admin screen lists them.
     *
     * Moved here verbatim from `Helpers::seoPageList()` (doc section 126), which now delegates to it. Pure data. `ConfigService` still calls the helper.
     */
    public function pageList()
    {
        return [
            'home_page', 'top_offers_page', 'brands_page', 'search_page', 'vehicle_search_page', 'about_us_page', 'contact_us_page', 'store_join_page', 'deliveryman_join_page', 'terms_and_conditions_page', 'privacy_policy_page', 'refund_policy_page', 'cancellation_policy_page', 'shipping_policy_page', 'latest_store_page', 'flash_sales', 'popular_store_page', 'coupons_page', 'best_sellers_page', 'top_rated_page', 'organic_page', 'recently_viewed_page', 'recently_ordered_page', 'wishlist_page', 'basic_medicine_page', 'common_conditions_page', 'store_near_you_page', 'restaurant_near_you_page', 'recommended_store_page',
        ];
    }
}
