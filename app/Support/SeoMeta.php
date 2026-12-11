<?php

namespace App\Support;

/**
 * The robots-style SEO flags of a page, item, store or vehicle (index, follow, snippet and preview limits), as the
 * `meta_data` JSON column holds them.
 *
 * Moved here verbatim from `Helpers::formatMetaData()` (doc section 125), which now delegates to it. Pure: it only
 * reads the submitted fields and the old value.
 * 11 calls in 10 other files still go through the helper (Rental, Service, the store and item services).
 */
final class SeoMeta
{
    public static function format(array $input, $oldMeta = [])
    {
        $meta = $oldMeta ?? [];
        $meta['meta_index'] = ($input['meta_index'] ?? 1);
        $meta['meta_no_follow'] = $input['meta_no_follow'] ?? null;
        $meta['meta_no_image_index'] = $input['meta_no_image_index'] ?? null;
        $meta['meta_no_archive'] = $input['meta_no_archive'] ?? null;
        $meta['meta_no_snippet'] = $input['meta_no_snippet'] ?? null;
        $meta['meta_max_snippet'] = (int) ($input['meta_max_snippet'] ?? 0);
        $meta['meta_max_snippet_value'] = isset($input['meta_max_snippet_value']) ? (int) $input['meta_max_snippet_value'] : null;
        $meta['meta_max_video_preview'] = (int) ($input['meta_max_video_preview'] ?? 0);
        $meta['meta_max_video_preview_value'] = isset($input['meta_max_video_preview_value']) ? (int) $input['meta_max_video_preview_value'] : null;
        $meta['meta_max_image_preview'] = (int) ($input['meta_max_image_preview'] ?? 0);
        $meta['meta_max_image_preview_value'] = $input['meta_max_image_preview_value'] ?? null;

        return $meta;
    }
}
