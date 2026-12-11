<?php

namespace App\Traits\Item;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\TempProduct;
use App\Rules\VideoFile;
use Illuminate\Http\Request;

/**
 * The product form's video field: what to validate, and what to persist.
 *
 * A product's video is either an uploaded file or a link, never both, and three different screens
 * have to agree on that -- create, update, and an edit queued for approval. The rules were
 * duplicated line for line in `Admin/ItemController` and `Vendor/ItemController`; this is the
 * shared home, extracted during the Phase 3 Item split (doc section 32).
 *
 * **Still duplicated elsewhere**, recorded rather than changed here because each belongs to another
 * slice: `Admin/ItemController` keeps its own copy of all but `resolveTempProductVideoData`
 * (Phase 4), `App\Http\Requests\Vendor\Item\ItemFormRequest` has its own `videoLinkRule()`, and
 * `App\Traits\Model\HasProductVideoPreviewTrait` its own `normalizeVideoLink()`.
 */
trait HandlesProductVideo
{
    private function productVideoValidationRules(): array
    {
        return [
            'video_upload_type' => 'nullable|in:file,link',
            'video' => VideoFile::rules('nullable', $this->productVideoMaxSizeKb()),
            'video_link' => ['nullable', $this->videoLinkRule()],
            'remove_video' => 'nullable|in:0,1',
        ];
    }

    private function productVideoMaxSizeKb(): int
    {
        return Helpers::productVideoMaxUploadSizeMb() * 1024;
    }

    private function videoLinkRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if (! $value) {
                return;
            }

            if (! filter_var($value, FILTER_VALIDATE_URL)) {
                $fail('Please enter a valid video link.');
                return;
            }

            $scheme = strtolower(parse_url($value, PHP_URL_SCHEME) ?? '');
            if (! in_array($scheme, ['http', 'https'])) {
                $fail('Please enter a valid video link.');
            }
        };
    }

    private function getRequestedVideoType(Request $request, ?string $video = null, ?string $videoLink = null): string
    {
        if ($request->video_upload_type) {
            return $request->video_upload_type;
        }

        return $videoLink ? 'link' : 'file';
    }

    private function normalizeVideoLink(?string $videoLink): ?string
    {
        $videoLink = trim((string) $videoLink);

        return $videoLink !== '' ? $videoLink : null;
    }

    private function resolvePersistedVideoData(Request $request, ?string $currentVideo = null, ?string $currentVideoLink = null): array
    {
        $type = $this->getRequestedVideoType($request, $currentVideo, $currentVideoLink);

        if ($type === 'link') {
            return [
                'video' => null,
                'video_link' => $this->normalizeVideoLink($request->video_link),
            ];
        }

        if ($request->hasFile('video')) {
            return [
                'video' => $currentVideo
                    ? Helpers::update('product/', $currentVideo, 'mp4', $request->file('video'), Helpers::productVideoMaxUploadSizeMb(), VIDEO_EXTENSION)
                    : Helpers::upload('product/', 'mp4', $request->file('video'), Helpers::productVideoMaxUploadSizeMb(), VIDEO_EXTENSION),
                'video_link' => null,
            ];
        }

        if ((int) $request->input('remove_video', 0) === 1) {
            return [
                'video' => null,
                'video_link' => null,
            ];
        }

        return [
            'video' => $currentVideo,
            'video_link' => null,
        ];
    }

    private function resolveCreateVideoData(Request $request, ?Item $gallerySourceItem = null): array
    {
        if (! $gallerySourceItem || ! $request->item_id || $request?->product_gellary != 1) {
            return $this->resolvePersistedVideoData($request);
        }

        if ($request->hasFile('video') || (int) $request->input('remove_video', 0) === 1) {
            return $this->resolvePersistedVideoData($request);
        }

        if ($request->video_upload_type === 'link' && $this->normalizeVideoLink($request->video_link)) {
            return $this->resolvePersistedVideoData($request);
        }

        $galleryVideoData = Helpers::duplicateProductVideoData($gallerySourceItem);

        return $this->resolvePersistedVideoData($request, $galleryVideoData['video'], $galleryVideoData['video_link']);
    }

    private function resolveTempProductVideoData(Request $request, TempProduct $tempItem, Item $data): array
    {
        $type = $this->getRequestedVideoType($request, $request?->temp_product == 1 ? $tempItem->video : $data->video, $request?->temp_product == 1 ? $tempItem->video_link : $data->video_link);

        if ($type === 'link') {
            if ($tempItem->video) {
                Helpers::check_and_delete('product/', $tempItem->video);
            }

            return [
                'video' => null,
                'video_link' => $this->normalizeVideoLink($request->video_link),
            ];
        }

        if ($request->hasFile('video')) {
            if ($tempItem->video) {
                Helpers::check_and_delete('product/', $tempItem->video);
            }

            return [
                'video' => Helpers::upload('product/', 'mp4', $request->file('video'), Helpers::productVideoMaxUploadSizeMb(), VIDEO_EXTENSION),
                'video_link' => null,
            ];
        }

        if ((int) $request->input('remove_video', 0) === 1) {
            if ($tempItem->video) {
                Helpers::check_and_delete('product/', $tempItem->video);
            }

            return [
                'video' => null,
                'video_link' => null,
            ];
        }

        if ($request?->temp_product == 1) {
            return [
                'video' => $tempItem->video,
                'video_link' => $tempItem->video_link,
            ];
        }

        if ($data->video_link) {
            if ($tempItem->video) {
                Helpers::check_and_delete('product/', $tempItem->video);
            }

            return [
                'video' => null,
                'video_link' => $data->video_link,
            ];
        }

        $copiedVideo = Helpers::copyStorageFile('product/', $data->video, Helpers::getStorageDiskByKey($data, 'video', 'public'));
        if ($tempItem->video && $tempItem->video !== $copiedVideo) {
            Helpers::check_and_delete('product/', $tempItem->video);
        }

        return [
            'video' => $copiedVideo,
            'video_link' => null,
        ];
    }
}
