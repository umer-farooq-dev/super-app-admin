<?php

namespace Modules\Rental\Support;

use App\CentralLogics\Helpers;
use App\Support\Storage\FileStorage;
use Illuminate\Http\Request;
use Modules\Rental\Entities\VehicleSeoData;

/**
 * Saves a vehicle's SEO step (meta title, description, image and robots settings) — the same
 * save the admin and vendor panel vehicle forms do in their addOrUpdateMetaData(), shared so the
 * vendor app API stores it the same way. Rules: VehicleFormInput::metaRules().
 */
class VehicleSeoMeta
{
    public const IMAGE_DIR = 'vehicle_meta_data/';

    /** Fields of the SEO step; a request with none of them leaves the saved meta alone. */
    private const FIELDS = [
        'meta_title', 'meta_description', 'meta_image', 'meta_image_deleted', 'meta_index', 'meta_no_follow',
        'meta_no_image_index', 'meta_no_archive', 'meta_no_snippet', 'meta_max_snippet', 'meta_max_snippet_value',
        'meta_max_video_preview', 'meta_max_video_preview_value', 'meta_max_image_preview', 'meta_max_image_preview_value',
    ];

    public static function sent(Request $request): bool
    {
        foreach (self::FIELDS as $field) {
            if ($request->has($field) || $request->hasFile($field)) {
                return true;
            }
        }

        return false;
    }

    public static function save(Request $request, int $vehicleId): VehicleSeoData
    {
        $meta = VehicleSeoData::firstOrNew(['vehicle_id' => $vehicleId]);

        if ((int) $request->input('meta_image_deleted') === 1 && $meta->image) {
            FileStorage::delete(self::IMAGE_DIR, $meta->image);
            $meta->image = null;
        }

        $meta->title = $request->input('meta_title');
        $meta->description = $request->input('meta_description');
        if ($request->hasFile('meta_image')) {
            $meta->image = FileStorage::upload(dir: self::IMAGE_DIR, image: $request->file('meta_image'));
        }
        $meta->meta_data = Helpers::formatMetaData($request->all(), $meta->meta_data);
        $meta->save();

        return $meta;
    }
}
