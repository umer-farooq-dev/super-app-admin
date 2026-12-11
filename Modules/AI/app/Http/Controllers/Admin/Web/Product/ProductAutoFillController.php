<?php

namespace Modules\AI\app\Http\Controllers\Admin\Web\Product;

use Modules\AI\app\Http\Requests\Admin\Product\VariationSetupRequest;
use Modules\AI\app\Http\Requests\Admin\Product\OtherVariationDataRequest;
use Modules\AI\app\Http\Requests\Admin\Product\AnalyzeImageRequest;
use App\Support\Storage\FileStorage;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Support\Cache\ApiCache;
use Modules\AI\app\Services\Products\Action\AiUsageService;
use Modules\AI\app\Services\Products\Action\ProductAutoFillService;
use Modules\AI\app\Services\Products\Response\ProductResponse;
use Modules\AI\app\Traits\ConversationTrait;

class ProductAutoFillController extends Controller
{
    use ConversationTrait;

    public function __construct(
        private ProductAutoFillService $productAutoFillService,
        private ProductResponse $productResponse,
        private AiUsageService $aiUsageService,
    ) {
        // The vendor panel's product form posts to these admin URLs too (module:item admits
        // vendors), with store_id and requestType in the form. For a vendor both are decided here:
        // its own store's quota, and the image quota for image work -- otherwise another store's
        // quota could be spent, or a request left without store_id or with another type ran free.
        $this->middleware(function ($request, $next) {
            if (auth('vendor')->check() || auth('vendor_employee')->check()) {
                $image = $request->route()?->getActionMethod() === 'analyzeImageAutoFill'
                    || $request->input('requestType') === 'image';
                $request->merge(['store_id' => StoreContext::id(), 'requestType' => $image ? 'image' : 'vendor']);
            }

            return $next($request);
        });

        if (getEnvMode() == 'demo') {
            $ip = request()->header('x-forwarded-for');
            $cacheKey = 'restricted_ip_'.$ip;

            $hits = (int) ApiCache::get('demo_throttle', $cacheKey, 0);

            if ($hits >= 10) {
                abort(403, translate('Demo mode allows limited uses of this feature, then it is disabled.') . ' ' . translate('Usage limit') . ': 10');
            }

            ApiCache::put('demo_throttle', $cacheKey, $hits + 1);
        }
    }

    public function titleAutoFill(Request $request)
    {

        $validated = $request->validate([
            'name' => 'required|string',
            'langCode' => 'nullable|string|max:20',
        ], [
            'name.required' => translate('Please provide a product name so the AI can generate a suitable title or description'),
            'name.max' => translate('The product name is too long.') . ' ' . translate('Character limit') . ': 255',
        ]);
        $quotaStore = $this->gate($request, 'vendor');

        $result = $this->productAutoFillService->titleAutoFill(
            $request->name,
            $request->langCode,
            $request->module_type
        );

        $this->charge($quotaStore, 'vendor');

        return $this->productResponse->titleAutoFill($result);
    }

    public function descriptionAutoFill(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'langCode' => 'nullable|string|max:20',
        ], [
            'name.required' => translate('Please provide a product name so the AI can generate a suitable title or description'),
            'name.max' => translate('The product name is too long.') . ' ' . translate('Character limit') . ': 255',
        ]);

        $quotaStore = $this->gate($request, 'vendor');

        $result = $this->productAutoFillService->descriptionAutoFill(
            $request->name,
            $request->langCode,
            $request->module_type,
            $request->input('length') === 'short'
        );

        $this->charge($quotaStore, 'vendor');

        return $this->productResponse->discriptionAutoFill($result);
    }

    public function GeneralSetupAutoFill(Request $request)
    {

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'required|string',
        ], [
            'name.required' => translate('Please provide a default name so the AI can generate data.'),
            'name.max' => translate('The product name is too long.') . ' ' . translate('Character limit') . ': 255',
            'description.required' => translate('Please provide a default description so the AI can generate data.'),
        ]);

        $quotaStore = $this->gate($request, 'vendor');

        $result = $this->productAutoFillService->generalSetupAutoFill(
            $request->name,
            $request->description,
            $request->store_id,
            $request->module_type
        );

        $this->charge($quotaStore, 'vendor');

        return $this->productResponse->productGeneralSetupAutoFill($result, $request->store_id, $request->module_type, $request->input('module_id'));
    }

    public function PriceOthersAutoFill(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ],
            [
                'name.required' => translate('Please provide a default name so the AI can generate data.'),
                'name.max' => translate('The product name is too long.') . ' ' . translate('Character limit') . ': 255',
                'description' => translate('Please provide a default description so the AI can generate data.'),
            ]);

        $quotaStore = $this->gate($request, 'vendor');

        $result = $this->productAutoFillService->PriceOthersAutoFill(
            $request->name,
            $request->description,
        );

        $this->charge($quotaStore, 'vendor');

        return $this->productResponse->productPriceOthersAutoFill($result);
    }

    public function seoSectionAutoFill(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);
        $quotaStore = $this->gate($request, 'vendor');
        $result = $this->productAutoFillService->seoSectionAutoFill(
            $request->name,
            $request->description,
        );

        $this->charge($quotaStore, 'vendor');

        return $this->productResponse->productseoAutoFill($result);
    }

    public function variationSetupAutoFill(VariationSetupRequest $request)
    {
        $quotaStore = $this->gate($request, 'vendor');

        $result = $this->productAutoFillService->variationSetupAutoFill(
            $request->name,
            $request->description,
        );

        $this->charge($quotaStore, 'vendor');

        return $this->productResponse->variationSetupAutoFill($result);
    }

    public function analyzeImageAutoFill(AnalyzeImageRequest $request)
    {
        $quotaStore = $this->gate($request, 'image');

        // Gates on the **image** quota and charges the **section** counter. That asymmetry is this
        // method's, not a slip in the move: 'vendor' here means "charge the section counter", and
        // it is what the screen has always done. Recorded in the doc as D-35.
        $this->charge($quotaStore, 'vendor');

        $result = $this->productAutoFillService->imageAnalysisAutoFill(
            imageUrl: $this->ai_image_data_url($request->image),
        );

        return $this->productResponse->analyzeImageAutoFill($result);
    }

    public function generateTitleSuggestions(Request $request)
    {
        $validated = $request->validate([
            'keywords' => 'required|string|max:255',
        ]);
        $quotaStore = $this->gate($request, 'vendor');
        $keywords = array_map('trim', explode(',', $request->keywords));
        $result = $this->productAutoFillService->generateTitleSuggestions($keywords);

        $this->charge($quotaStore, 'vendor');

        return $this->productResponse->generateTitleSuggestions($result);
    }

    public function getOtherVariationData(OtherVariationDataRequest $request)
    {
        // Unlike its eight siblings this one refuses with a JSON body at 403 rather than abort(),
        // and it gates on whichever quota the request type names -- so the gate is inline rather
        // than through gate(). The quota it charges follows the same type.
        $quotaKind = $request->requestType == 'image' ? 'image' : 'vendor';
        $quotaStore = $request->store_id ?: null;

        if ($quotaStore && $message = $this->aiUsageService->limitMessage($quotaStore, $quotaKind)) {
            return response()->json([
                'errors' => [
                    ['code' => 'order', 'message' => $message],
                ],
            ], 403);
        }

        $result = $this->productAutoFillService->otherVariationSetupAutoFill(
            $request->name,
            $request->description,
            $request->module_type
        );

        $this->charge($quotaStore, $quotaKind);

        return $this->productResponse->variationSetupAutoFill($result);
    }

    /**
     * Refuse with 403 when this request would take the store past its AI quota, and hand back the
     * store id to charge once the work is done -- null when there is nothing to charge.
     *
     * `$gatedType` is the request type this route gates on: `vendor` means the per-section quota,
     * `image` the image-upload one. A request of any other type, or one with no store, is not
     * metered at all -- an admin working on the product form spends nobody's quota.
     *
     * The limit itself being 0 or unset counts as "no quota", so the feature is off rather than
     * unlimited. That is `AiUsageService`'s rule and it is the same one this screen had inline.
     */
    private function gate(Request $request, string $gatedType): ?int
    {
        if ($request->requestType != $gatedType || ! $request->store_id) {
            return null;
        }

        if ($message = $this->aiUsageService->limitMessage($request->store_id, $gatedType)) {
            abort(403, $message);
        }

        return (int) $request->store_id;
    }

    /**
     * Charge one use against the store, after the work succeeded. `vendor` charges the section
     * counter, `image` the image one.
     */
    private function charge(?int $storeId, string $counterType): void
    {
        if ($storeId) {
            $this->aiUsageService->recordUsage($storeId, $counterType, 1, 1);
        }
    }
}
