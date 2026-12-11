<?php

namespace Modules\Rental\Services\Vehicle;

use App\CentralLogics\Helpers;
use App\Navigation\VendorNav;
use App\Services\BaseService;
use App\Traits\Customer\PersonalizationTrait;
use App\Traits\Item\ItemRatingTrait;
use App\Traits\Store\StoreDataTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use App\Support\Storage\FileStorage;
use Modules\Rental\Entities\VehicleReview;
use App\Services\Store\StoreService;
use Modules\Rental\Services\Vehicle\VehicleService;

class VehicleReviewService extends BaseService
{
    use PersonalizationTrait, ItemRatingTrait, StoreDataTrait;

    private const ATTACHMENT_DIR = 'review';

    /**
     * Whether the vendor panel may show and act on reviews: the role/switch gate plus the store's
     * plan, the way the `module:reviews` and `subscription:reviews` middleware on the Reviews page
     * judge them (commission stores and the Business level have no plan limit).
     */
    public function panelAllowed(): bool
    {
        if (! VendorNav::can('reviews')) {
            return false;
        }
        $store = Helpers::get_store_data();
        // A store under review is refused reviews by VendorMiddleware; the card and links follow it.
        if ($store && ! $store->isApproved()) {
            return false;
        }

        // The plan rule lives in this helper and the Subscription middleware; do not copy it here.
        return Helpers::vendor_route_subscription_ok('vendor.rental.reviews', 'reviews');
    }

    public function getProviderList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->ownerList('provider_id', $filters['provider_id'] ?? null, $filters, $paginate);
    }
    /** Columns the panel review tables (and their exports) sort by (`sort` query key). */
    public const PANEL_SORTABLE = ['review_id', 'vehicle', 'customer', 'rating', 'date', 'reply', 'status'];

    /**
     * Reviews for the admin / vendor panel tables and their exports, so a file holds exactly the
     * rows the table shows. A `vehicle_id` key, when present, always narrows (a vehicle with no
     * reviews exports an empty file); `provider_id` keeps a vendor to its own reviews.
     *
     * @param array{vehicle_id?: mixed, provider_id?: mixed, search?: ?string, sort?: ?string, direction?: ?string} $filters
     */
    public function panelQuery(array $filters): Builder
    {
        return VehicleReview::query()
            ->when(array_key_exists('vehicle_id', $filters), fn ($query) => $query->where('vehicle_id', $filters['vehicle_id']))
            ->when($filters['provider_id'] ?? null, fn ($query, $providerId) => $query->where('provider_id', $providerId))
            ->when(filled($filters['search'] ?? null) && is_scalar($filters['search']), fn ($query) => $this->applyPanelSearch($query, (string) $filters['search']))
            ->tap(fn ($query) => $this->applyPanelSort($query, $filters['sort'] ?? null, $filters['direction'] ?? null));
    }
    private function applyPanelSearch(Builder $query, string $search): void
    {
        foreach (array_filter(explode(' ', $search), fn ($key) => $key !== '') as $key) {
            $query->where(function ($group) use ($key) {
                $group->orWhere('comment', 'LIKE', '%'.$key.'%')
                    ->orWhere('reply', 'LIKE', '%'.$key.'%')
                    ->orWhere('review_id', 'LIKE', '%'.$key.'%')
                    ->orWhereHas('customer', fn ($customer) => $customer->where('f_name', 'LIKE', '%'.$key.'%')
                        ->orWhere('l_name', 'LIKE', '%'.$key.'%')
                        ->orWhere('phone', 'LIKE', '%'.$key.'%'))
                    ->orWhereHas('vehicle', fn ($vehicle) => $vehicle->where('name', 'LIKE', '%'.$key.'%'));
            });
        }
    }
    /** Whitelisted sort, newest first otherwise; never raw input in orderBy. */
    private function applyPanelSort(Builder $query, mixed $sort, mixed $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        $columns = match (in_array($sort, self::PANEL_SORTABLE, true) ? $sort : null) {
            // review_id is the trip id, "-2", "-3" for a second review of it: trip order reads right.
            'review_id' => ['vehicle_reviews.trip_id'],
            'vehicle' => [DB::table('vehicles')->select('name')->whereColumn('vehicles.id', 'vehicle_reviews.vehicle_id')->limit(1)],
            'customer' => [DB::table('users')->selectRaw("CONCAT(COALESCE(f_name, ''), ' ', COALESCE(l_name, ''))")->whereColumn('users.id', 'vehicle_reviews.user_id')->limit(1)],
            'rating' => ['vehicle_reviews.rating'],
            'date' => ['vehicle_reviews.created_at'],
            // Not replied yet sorts as the oldest reply.
            'reply' => ['vehicle_reviews.replied_at'],
            'status' => ['vehicle_reviews.status'],
            default => [],
        };

        if (! $columns) {
            $query->latest()->orderByDesc('vehicle_reviews.id');

            return;
        }
        foreach ($columns as $column) {
            $query->orderBy($column, $direction);
        }
        $query->orderBy('vehicle_reviews.id', $direction);
    }
    public function alreadyReviewed(array $keys): bool
    {
        return VehicleReview::where('vehicle_id', $keys['vehicle_id'] ?? null)
            ->where('user_id', $keys['user_id'] ?? null)
            ->where('trip_id', $keys['trip_id'] ?? null)
            ->where('vehicle_identity_id', $keys['vehicle_identity_id'] ?? null)
            ->exists();
    }
    /**
     * Why this customer can't review this unit, or null (decision 9): the trip must be theirs and
     * completed (403), and the unit must have been assigned to that trip for that vehicle (422).
     *
     * @return array{status: int, message: string}|null
     */
    public function refusal(array $keys): ?array
    {
        $trip = \Modules\Rental\Entities\Trips::query()
            ->whereKey($keys['trip_id'] ?? null)
            ->where('user_id', $keys['user_id'] ?? null)
            ->where('is_guest', 0)
            ->first(['id', 'trip_status']);

        if (! $trip) {
            return ['status' => 403, 'message' => translate('messages.You can only review your own trips')];
        }

        if ($trip->trip_status !== 'completed') {
            return ['status' => 403, 'message' => translate('messages.You can review a trip once it is completed')];
        }

        $assigned = \Modules\Rental\Entities\TripVehicleDetails::query()
            ->where('trip_id', $trip->id)
            ->where('vehicle_id', $keys['vehicle_id'] ?? null)
            ->where('vehicle_identity_id', $keys['vehicle_identity_id'] ?? null)
            ->exists();

        return $assigned ? null : ['status' => 422, 'message' => translate('messages.This vehicle was not assigned to this trip')];
    }
    public function submit(array $data): VehicleReview
    {
        $attachments = $this->storeAttachments($data['attachment_files'] ?? []);

        return DB::transaction(function () use ($data, $attachments) {
            $review = new VehicleReview();
            $review->user_id = $data['user_id'];
            $review->provider_id = $data['provider_id'];
            $review->module_id = $data['module_id'];
            $review->trip_id = $data['trip_id'];
            $review->vehicle_id = $data['vehicle_id'];
            $review->vehicle_identity_id = $data['vehicle_identity_id'];
            $review->comment = $data['comment'];
            $review->rating = $data['rating'];
            $review->attachment = json_encode($attachments);
            $review->save();

            $this->applyProviderRating($review->provider_id, $data['rating']);
            $this->applyVehicleRating($data['vehicle_id'], $data['rating']);
            $this->recordVehicleAction((int) $data['user_id'], (int) $data['vehicle_id'], 'review', $data['module_id']);

            return $review;
        });
    }
    public function getVehicleList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->ownerList('vehicle_id', $filters['vehicle_id'] ?? null, $filters, $paginate);
    }
    public function findReplyTarget(mixed $id, mixed $providerId): ?VehicleReview
    {
        return VehicleReview::where('provider_id', $providerId)->find($id);
    }
    public function updateReply(VehicleReview $review, ?string $reply): VehicleReview
    {
        $review->reply = $reply;
        $review->replied_at = now();
        $review->save();

        return $review;
    }
    public function findForIdentityAndTrip(mixed $vehicleIdentityId, mixed $tripId): ?VehicleReview
    {
        return VehicleReview::where([
            'vehicle_identity_id' => $vehicleIdentityId,
            'trip_id' => $tripId,
        ])->first();
    }
    private function ownerList(string $ownerColumn, mixed $ownerId, array $filters, array $paginate): LengthAwarePaginator
    {
        return VehicleReview::with($this->relations())
            ->where($ownerColumn, $ownerId)
            ->when($filters['search'] ?? null, fn ($query, $search) => $this->applySearch($query, $search))
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }
    private function storeAttachments(array $files): array
    {
        return FileStorage::uploadAttachments(self::ATTACHMENT_DIR, array_filter($files));
    }
    private function applyProviderRating(mixed $providerId, int $rating): void
    {
        $store = app(StoreService::class)->find($providerId);

        if (! $store) {
            return;
        }

        $store->rating = $this->updateRating($store->rating, $rating);
        $store->save();
    }
    private function applyVehicleRating(mixed $vehicleId, int $rating): void
    {
        $vehicle = app(VehicleService::class)->find($vehicleId);

        if (! $vehicle) {
            return;
        }

        $vehicle->rating = self::updateRatingHistogram($vehicle->rating, $rating);
        $vehicle->avg_rating = self::averageRating(json_decode($vehicle->rating, true));
        $vehicle->save();
        $vehicle->increment('total_reviews');
    }
    private function relations(): array
    {
        return [
            'customer' => fn ($query) => $query->select('id', 'f_name', 'l_name')->withStorage(),
            'vehicle' => fn ($query) => $query->select('id', 'name', 'thumbnail')->withStorage(),
        ];
    }
    private function applySearch(mixed $query, string $search): mixed
    {
        $keywords = array_filter(explode(' ', $search));

        return $query->where(function ($builder) use ($keywords, $search) {
            $builder->whereHas('vehicle', function ($vehicle) use ($keywords) {
                foreach ($keywords as $keyword) {
                    $vehicle->where('name', 'like', "%{$keyword}%");
                }
            })->orWhereHas('customer', function ($customer) use ($keywords) {
                foreach ($keywords as $keyword) {
                    $customer->where('f_name', 'like', "%{$keyword}%")->orWhere('l_name', 'like', "%{$keyword}%");
                }
            })->orWhere('rating', $search)->orWhere('review_id', $search);
        });
    }
}
