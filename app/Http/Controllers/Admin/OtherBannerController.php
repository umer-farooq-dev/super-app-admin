<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OtherBannerStoreRequest;
use App\Http\Requests\Admin\VideoContentStoreRequest;
use App\Http\Requests\Admin\VideoImageStoreRequest;
use App\Http\Requests\Admin\WhyChooseStoreRequest;
use App\Models\ModuleWiseBanner;
use App\Models\ModuleWiseWhyChoose;
use App\Services\Marketing\ModuleWiseBannerService;
use App\Services\Marketing\ModuleWiseWhyChooseService;
use App\Support\Storage\FileStorage;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\View\View;

/**
 * Promotional banners, "why choose us" cards and the video section (Phase 4 slice 12, §53).
 *
 * The two model imports are **type hints only** — the two `destroy` actions take a route-bound
 * model, as they did — and the ratchet is about `Model::` static calls, not type hints.
 *
 * The API side reads these tables (`ModuleBannerController`, `WhyChooseController`) and never
 * writes them, so there is no twin here (checked per §35).
 */
class OtherBannerController extends Controller
{
    const COMBINED_PROMOTIONAL_BANNER_MODULE_TYPES = ['grocery', 'food', 'ecommerce', 'service'];

    /** The three content pairs the video section stores, in the order the form posts them. */
    private const VIDEO_CONTENT_FIELDS = [
        'content1_title', 'content1_subtitle',
        'content2_title', 'content2_subtitle',
        'content3_title', 'content3_subtitle',
    ];

    public function __construct(
        protected ModuleWiseBannerService $bannerService,
        protected ModuleWiseWhyChooseService $whyChooseService,
    ) {
        /**
         * Hiding the menu is not a rule on its own: an admin who switches module with one of these
         * pages open, or types the URL, would still reach it. A type whose `other_banners` flag is
         * off in config/module.php (pharmacy, since 4.2.1) gets a 404 on every action here.
         */
        $this->middleware(function ($request, $next) {
            abort_unless(config('module.'.Config::get('module.current_module_type').'.other_banners'), 404);

            return $next($request);
        });
    }

    public function promotional_index(): View
    {
        $module_type = Config::get('module.current_module_type');

        if (! in_array($module_type, self::COMBINED_PROMOTIONAL_BANNER_MODULE_TYPES)) {
            return view("admin-views.other-banners.{$module_type}-index");
        }

        return view('admin-views.other-banners.promotional-index', [
            'bottom_section_banner' => $this->bannerService->adminBottomSectionBanner($this->moduleId()),
        ]);
    }

    public function promotional_why_choose(): View
    {
        return view('admin-views.other-banners.parcel-why-choose', [
            'banners' => $this->whyChooseService->getAdminList($this->moduleId()),
        ]);
    }

    public function promotional_video(): View
    {
        return view('admin-views.other-banners.parcel-video', [
            'videoBanners' => $this->bannerService->adminVideoBannersByKey($this->moduleId()),
        ]);
    }

    /**
     * A parcel module adds a new row per upload; every other type edits the one row for that key.
     * Both are the original's — see `ModuleWiseBannerService::savePromotional()`.
     */
    public function promotional_store(OtherBannerStoreRequest $request): RedirectResponse
    {
        $this->bannerService->savePromotional(
            $this->moduleId(),
            $request->key,
            FileStorage::upload('promotional_banner/', $request->file('image')),
            Config::get('module.current_module_type') === 'parcel'
        );

        Toastr::success(translate('messages.Banner setup updated'));

        return back();
    }

    public function promotional_edit(mixed $id): View|RedirectResponse
    {
        $banner = $this->bannerService->findWithStorage($id);

        if (! $banner) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        return view('admin-views.other-banners.parcel-promotional-edit', compact('banner'));
    }

    public function promotional_update(Request $request, mixed $id): RedirectResponse
    {
        $banner = $this->bannerService->findWithStorage($id);

        // Guarded as of §53.2: an unknown id used to answer 500.
        if (! $banner) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $this->bannerService->updateValue($banner, $request->has('image')
            ? FileStorage::update('promotional_banner/', $banner->value, $request->file('image'))
            : $banner->value);

        Toastr::success(translate('messages.Banner updated'));

        return redirect()->route('admin.promotional-banner.add-new');
    }

    public function promotional_status(Request $request): RedirectResponse
    {
        if ($refusal = $this->demoRefusal($request->id)) {
            return $refusal;
        }

        $this->bannerService->updateStatus(
            $this->bannerService->findOrFail($request->id),
            $request->status
        );

        Toastr::success(translate('messages.Banner status updated'));

        return back();
    }

    public function promotional_destroy(ModuleWiseBanner $banner): RedirectResponse
    {
        if ($refusal = $this->demoDeleteRefusal($banner->id)) {
            return $refusal;
        }

        $this->bannerService->delete($banner);

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function why_choose_store(WhyChooseStoreRequest $request): RedirectResponse
    {
        $input = $request->all();

        // Not a validation rule: the original answered a Toastr for a blank default title, and a
        // rule would turn that into a field error the form does not render.
        if ($this->whyChooseService->defaultTitleIsBlank($input)) {
            Toastr::error(translate('Default data is required'));

            return back();
        }

        $this->whyChooseService->create(
            $this->moduleId(),
            $input,
            FileStorage::upload('why_choose/', $request->file('image'))
        );

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function why_choose_edit(mixed $id): View|RedirectResponse
    {
        $banner = $this->whyChooseService->findWithTranslations($id);

        // Guarded as of §53.2: the blade dereferenced a null and answered 500.
        if (! $banner) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        return view('admin-views.other-banners.parcel-why-choose-edit', compact('banner'));
    }

    public function why_choose_update(Request $request, mixed $id): RedirectResponse
    {
        $banner = $this->whyChooseService->findWithStorage($id);

        // Guarded as of §53.2: an unknown id used to answer 500.
        if (! $banner) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $this->whyChooseService->update($banner, $request->all(), $request->has('image')
            ? FileStorage::update('why_choose/', $banner->image, $request->file('image'))
            : $banner->image);

        Toastr::success(translate('messages.Banner updated'));

        return redirect()->route('admin.promotional-banner.add-why-choose');
    }

    public function why_choose_status(Request $request): RedirectResponse
    {
        if ($refusal = $this->demoRefusal($request->id)) {
            return $refusal;
        }

        $this->whyChooseService->updateStatus(
            $this->whyChooseService->findOrFail($request->id),
            $request->status
        );

        Toastr::success(translate('messages.Banner status updated'));

        return back();
    }

    public function why_choose_destroy(ModuleWiseWhyChoose $banner): RedirectResponse
    {
        if ($refusal = $this->demoDeleteRefusal($banner->id)) {
            return $refusal;
        }

        $this->whyChooseService->delete($banner);

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    /** Six rows, one loop — the original wrote the same eight lines out six times (§53.1). */
    public function video_content_store(VideoContentStoreRequest $request): RedirectResponse
    {
        if ($refusal = $this->demoDisabledRefusal()) {
            return $refusal;
        }

        $input = $request->all();
        $moduleId = $this->moduleId();

        foreach (self::VIDEO_CONTENT_FIELDS as $field) {
            $this->bannerService->saveVideoValue(
                $moduleId, $field, $this->defaultValue($input, $field), $input
            );
        }

        Toastr::success(translate('messages.Video / image content setup updated'));

        return back();
    }

    public function video_image_store(VideoImageStoreRequest $request): RedirectResponse
    {
        if ($refusal = $this->demoDisabledRefusal()) {
            return $refusal;
        }

        $input = $request->all();
        $moduleId = $this->moduleId();

        // Only `section_title` is language-dependent; the other four were saved without a
        // translation call and still are.
        $this->bannerService->saveVideoValue(
            $moduleId, 'section_title', $this->defaultValue($input, 'section_title'), $input
        );

        $this->bannerService->saveVideoValue($moduleId, 'banner_type', $request->banner_type, translate: false);

        $this->bannerService->saveVideoValue($moduleId, 'banner_video',
            $request->banner_video ?? $this->bannerService->currentVideoValue($moduleId, 'banner_video'),
            translate: false);

        $image = $this->bannerService->currentVideoValue($moduleId, 'banner_image');
        $this->bannerService->saveVideoValue($moduleId, 'banner_image', $request->has('banner_image')
            ? FileStorage::update('promotional_banner/', $image, $request->file('banner_image'))
            : $image, translate: false);

        $video = $this->bannerService->currentVideoValue($moduleId, 'banner_video_content');
        $this->bannerService->saveVideoValue($moduleId, 'banner_video_content', $request->has('banner_video_content')
            // The original passed the file's extension as `Helpers::update()`'s `$format`, which
            // that method ignores entirely — FileStorage derives the format from the file itself.
            // Passing it on here would have landed in `$maxSizeMb`.
            ? FileStorage::update('promotional_banner/video/', $video, $request->file('banner_video_content'))
            : $video, translate: false);

        Toastr::success(translate('messages.Video / image content setup updated'));

        return back();
    }

    private function moduleId(): mixed
    {
        return Config::get('module.current_module_id');
    }

    private function defaultValue(array $input, string $field): mixed
    {
        return ($input[$field] ?? [])[array_search('default', $input['lang'] ?? [])] ?? null;
    }

    /** The demo build protects banner 1 from being switched off. */
    private function demoRefusal(mixed $id): ?RedirectResponse
    {
        if (getEnvMode() == 'demo' && $id == 1) {
            Toastr::warning('Sorry!You can not inactive this banner!');

            return back();
        }

        return null;
    }

    private function demoDeleteRefusal(mixed $id): ?RedirectResponse
    {
        if (getEnvMode() == 'demo' && $id == 1) {
            Toastr::warning(translate('messages.You can not delete this banner please add a new banner to delete'));

            return back();
        }

        return null;
    }

    private function demoDisabledRefusal(): ?RedirectResponse
    {
        if (getEnvMode() == 'demo') {
            Toastr::info(translate('messages.Update option is disable for demo'));

            return back();
        }

        return null;
    }
}
