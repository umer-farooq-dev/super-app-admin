<?php

namespace App\Services\Item;

use App\CentralLogics\Helpers;
use App\Models\ItemSeoData;
use App\Models\TempProduct;
use App\Services\BaseService;
use Illuminate\Http\Request;

class ItemSeoDataService extends BaseService
{
    public function updateOrCreateForTempItem(mixed $tempItemId): ItemSeoData
    {
        return ItemSeoData::updateOrCreate(['temp_item_id' => $tempItemId], ['item_id' => null]);
    }

    public function updateOrCreateForItem(mixed $itemId): ItemSeoData
    {
        return ItemSeoData::updateOrCreate(['item_id' => $itemId]);
    }

    public function findImage(mixed $itemId): mixed
    {
        return ItemSeoData::where('item_id', $itemId)->value('image');
    }

    /**
     * Save the SEO block for an item, or for a pending edit of one.
     *
     * Ported out of a private method that Vendor/ItemController carried three times over
     * (Phase 3, doc section 32). `Admin/ItemController` still has the same method minus the
     * `$temp` branch -- a ready dedup for Phase 4.
     *
     * The temp branch inherits the live item's meta image when the pending row has none and the
     * form uploaded none: without it, submitting an edit that does not touch the image would
     * publish the product with its social preview blanked.
     */
    public function saveFor(Request $request, mixed $itemId, bool $temp = false): bool
    {
        $seoData = $temp
            ? $this->updateOrCreateForTempItem($itemId)
            : $this->updateOrCreateForItem($itemId);

        if ($temp && ! $seoData->image && ! $request->hasFile('meta_image')) {
            $liveItemId = TempProduct::where('id', $itemId)->value('item_id');

            if ($liveItemId) {
                $seoData->image = $this->findImage($liveItemId) ?: $seoData->image;
            }
        }

        $imageFile = $request->hasFile('meta_image') ? $request->file('meta_image') : $seoData->image;
        $extension = $request->hasFile('meta_image') ? $imageFile->getClientOriginalExtension() : 'png';

        if ($request->has('meta_image_deleted') && $request->meta_image_deleted == 1) {
            Helpers::check_and_delete('item_meta_data/', $seoData->image);
            $seoData->image = null;
        }

        $seoData->title = $request->meta_title;
        $seoData->description = $request->meta_description;
        $seoData->image = $request->file('meta_image')
            ? Helpers::upload(dir: 'item_meta_data/', format: $extension, image: $imageFile)
            : $seoData->image;
        $seoData->meta_data = Helpers::formatMetaData($request->all(), $seoData->meta_data);

        $seoData->save();

        return true;
    }

    /** The SEO row of a pending item, or null. */
    public function findByTempItemId($item)
    {
        return ItemSeoData::where('temp_item_id', $item->temp_product?->id)->first();
    }

    /** Saves the SEO row of an item. */
    public function saveForItem($item_id)
    {
        return ItemSeoData::updateOrCreate([
            'item_id' => $item_id,
        ]);
    }
}
