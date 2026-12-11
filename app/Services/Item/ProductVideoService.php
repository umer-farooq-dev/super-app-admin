<?php

namespace App\Services\Item;

use App\Support\Storage\FileStorage;

/**
 * Two rules about a product's video that the item forms share.
 *
 * Both were moved here from `Helpers` (doc section 125), which now delegates to them. The `self::` calls the
 * bodies made to Helpers' own storage wrappers are now the `FileStorage` calls those wrappers made.
 * 12 calls to the size helper in 6 files and 2 calls to the duplicate helper in 2 files still go through `Helpers`.
 */
class ProductVideoService
{
    /** The biggest video the admin may upload, in MB: the product video limit, or the server's `post_max_size` if smaller. */
    public function maxUploadSizeMb(): int
    {
        return FileStorage::maxUploadSizeMb(PRODUCT_VIDEO_MAX_FILE_SIZE);
    }

    /**
     * The video fields to give a copy of `$product`: its uploaded file copied to a new name, else its link, else nothing.
     * A missing product answers both null.
     */
    public function duplicateData($product): array
    {
        if (! $product) {
            return [
                'video' => null,
                'video_link' => null,
            ];
        }

        if ($product?->video) {
            return [
                'video' => FileStorage::copyStorageFile('product/', $product->video, FileStorage::getStorageDiskByKey($product, 'video', 'public')),
                'video_link' => null,
            ];
        }

        return [
            'video' => null,
            'video_link' => $product?->video_link ?: null,
        ];
    }
}
