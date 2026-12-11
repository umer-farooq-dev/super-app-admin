<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Customer\Store;

use Carbon\Carbon;
use App\Http\Controllers\Api\BaseApiController;
use App\Http\Resources\Common\Store\StoreDetailResource;
use App\Services\Store\StoreService;
use App\Traits\Store\StorePayloadTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Rental\Http\Resources\Customer\Store\ProviderListResource;
use App\Traits\Api\ApiRequestContextTrait;
use App\Services\System\BusinessSettingService;

class ProviderController extends BaseApiController
{
    use ApiRequestContextTrait;
    use StorePayloadTrait;

    public function __construct(
        private readonly StoreService $storeService
    ) {}

    public function show(Request $request, mixed $provider): JsonResponse
    {
        $store = $this->storeService->findProviderDetail($provider);

        if (! $store) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'provider_not_found');
        }

        if ($customerId = auth('api')->id()) {
            $this->storeService->recordVisit($store->id, $customerId);
        }

        $store = $this->loadStoreRelations($store);

        // The provider's own trip limits, so the apps' duration / distance pickers can follow them
        // (the cart and booking enforce the same limits).
        return $this->responseFormatter(config('response.default_200'), new StoreDetailResource($store, [
            'trip_limits' => \Modules\Rental\Services\RentalProviderSettingsService::limitsFromConfig($store->storeConfig),
            'is_open' => $this->openAt($store, $this->pickupTime($request)),
        ]));
    }

    /** The `date` sent as the pickup time, or now when none (or unreadable). */
    private function pickupTime(Request $request): Carbon
    {
        $date = $request->input('date');

        return is_string($date) && $date !== '' && strtotime($date) !== false ? Carbon::parse($date) : now();
    }

    /**
     * Open at `$at` by the opening-hours rule booking applies (StoreService::findWithOpenStateAt),
     * read from the schedules already loaded for the payload.
     */
    private function openAt(mixed $store, Carbon $at): bool
    {
        $time = $at->format('H:i:s');

        return collect($store->schedules)->contains(fn ($slot) => (int) $slot->day === (int) $at->format('w')
            && $slot->opening_time < $time && $slot->closing_time > $time);
    }

    public function latest(Request $request): JsonResponse
    {
        return $this->providerList($this->storeService->getProviderLatestList($this->filters($request), $this->pagination($request)));
    }

    public function popular(Request $request): JsonResponse
    {
        return $this->providerList($this->storeService->getProviderPopularList($this->filters($request), $this->pagination($request)));
    }

    public function verified(Request $request): JsonResponse
    {
        if (! app(BusinessSettingService::class)->value('verified_seller_badge')) {
            return $this->providerList(['total_size' => 0, 'stores' => [], 'paginator' => $this->emptyPaginator($this->perPage($request), $this->page($request))]);
        }

        return $this->providerList($this->storeService->getProviderVerifiedList($this->filters($request), $this->pagination($request)));
    }

    private function filters(Request $request): array
    {
        $this->applyZoneIds($request);

        return [
            'zone_id' => $request->header('zoneId'),
            'longitude' => $request->header('longitude'),
            'latitude' => $request->header('latitude'),
            'user_id' => auth('api')->id(),
        ];
    }

    private function pagination(Request $request): array
    {
        return ['per_page' => $this->perPage($request), 'page' => $this->page($request)];
    }

    private function providerList(array $payload): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), [
            'data' => ProviderListResource::renderList($payload['stores'] ?? []),
            'pagination' => $this->paginateFormatter($payload['paginator']),
        ]);
    }
}
