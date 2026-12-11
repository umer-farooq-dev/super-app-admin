<?php

namespace Database\Seeders;

use App\Models\PharmacyStoreItem;
use App\Models\PrescriptionRequest;
use App\Models\Store;
use App\Services\Prescription\PrescriptionOfferService;
use App\Services\Prescription\PrescriptionRequestService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

class PrescriptionRequestSeeder extends Seeder
{
    private const TYPED_MEDICINES = ['Omeprazole 20 mg', 'Montelukast 10 mg', 'Cetirizine 10 mg', 'Losartan 50 mg', 'Metformin 500 mg', 'Azithromycin 500 mg', 'Pantoprazole 40 mg', 'Amlodipine 5 mg'];

    private const INSTRUCTIONS = [null, 'Need these by evening, please', 'Please call before delivery', 'Will pick up from the store', 'Generic brand is fine', 'Full course for 7 days', 'Urgent, my father needs it today'];

    public function run(): void
    {
        $requestService = app(PrescriptionRequestService::class);
        $offerService = app(PrescriptionOfferService::class);

        $stores = Store::where('status', 1)->where('prescription_order', 1)
            ->whereHas('module', fn ($module) => $module->where('module_type', 'pharmacy'))
            ->get();
        $offeringStores = $stores->filter(fn (Store $store) => $this->inStockListings(storeId: $store->id)->isNotEmpty())->values();
        $images = collect(Storage::disk('public')->files(PrescriptionRequest::IMAGE_DIR))->map(fn ($path) => basename($path))->values();

        $zoneId = $offeringStores->first()?->zone_id;
        $moduleId = $offeringStores->first()?->module_id;
        $addresses = DB::table('customer_addresses')->where('zone_id', $zoneId)->whereNotNull('user_id')->get();

        if ($offeringStores->isEmpty() || $images->isEmpty() || $addresses->isEmpty()) {
            $this->command->error('Needs an active pharmacy with in-stock listings, a customer address in its zone and images in storage/app/public/'.PrescriptionRequest::IMAGE_DIR);

            return;
        }
        $scenarios = array_merge(
            array_fill(0, 8, 'pending'),
            array_fill(0, 8, 'offered'),
            array_fill(0, 5, 'assigned'),
            array_fill(0, 4, 'assigned_offered'),
            array_fill(0, 3, 'cancelled'),
            array_fill(0, 2, 'cancelled_offered'),
        );

        Event::fakeFor(function () use ($scenarios, $addresses, $images, $zoneId, $moduleId, $stores, $offeringStores, $requestService, $offerService) {
            foreach ($scenarios as $scenario) {
                $address = $addresses->random();
                $orderType = Arr::random(['delivery', 'delivery', 'take_away']);
                $createdAt = now()->subDays(rand(0, 30))->subMinutes(rand(0, 1440));

                $prescriptionRequest = PrescriptionRequest::create([
                    'user_id' => $address->user_id,
                    'module_id' => $moduleId,
                    'zone_id' => $zoneId,
                    'order_type' => $orderType,
                    'images' => $images->random(min(rand(1, 4), $images->count()))->map(fn ($img) => ['img' => $img, 'storage' => 'public'])->values()->all(),
                    'instructions' => Arr::random(self::INSTRUCTIONS),
                    'address' => $orderType === 'delivery' ? [
                        'address' => $address->address,
                        'contact_person_name' => $address->contact_person_name,
                        'contact_person_number' => $address->contact_person_number,
                        'address_type' => $address->address_type,
                        'road' => $address->road,
                        'house' => $address->house,
                        'floor' => $address->floor,
                    ] : null,
                    'latitude' => $orderType === 'delivery' ? $address->latitude : null,
                    'longitude' => $orderType === 'delivery' ? $address->longitude : null,
                    'status' => PrescriptionRequest::STATUS_PENDING,
                ]);
                $prescriptionRequest->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->saveQuietly();

                if (in_array($scenario, ['assigned', 'assigned_offered'])) {
                    $assignee = $scenario === 'assigned' ? $stores->random() : $offeringStores->random();
                    $requestService->assign(prescriptionRequest: $prescriptionRequest, storeId: $assignee->id);
                    $prescriptionRequest->refresh();
                }

                $offerers = match ($scenario) {
                    'offered', 'cancelled_offered' => $offeringStores->random(rand(1, $offeringStores->count())),
                    'assigned_offered' => $offeringStores->where('id', $prescriptionRequest->assigned_store_id),
                    default => collect(),
                };

                foreach ($offerers as $store) {
                    [$available, $unavailable] = $this->offerLines(storeId: $store->id);
                    $offerService->submit(prescriptionRequest: $prescriptionRequest, store: $store, available: $available, unavailable: $unavailable)
                        ?->forceFill(['created_at' => $createdAt->copy()->addHours(rand(1, 20))])->saveQuietly();
                }

                if (in_array($scenario, ['cancelled', 'cancelled_offered'])) {
                    $requestService->cancel(prescriptionRequest: $prescriptionRequest);
                }
            }
        });

        $this->command->info(count($scenarios).' prescription requests seeded in zone '.$zoneId.'; offers from stores '.$offeringStores->pluck('id')->implode(', '));
    }

    private function inStockListings(int $storeId): Collection
    {
        return PharmacyStoreItem::withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->where('status', 1)
            ->where('stock', '>', 0)
            ->whereHas('item', fn ($item) => $item->where('status', 1)->where('is_approved', 1))
            ->get()
            ->filter(fn (PharmacyStoreItem $listing) => empty($listing->variations) || collect($listing->variations)->contains(fn ($variation) => ($variation['stock'] ?? 0) > 0))
            ->values();
    }

    private function offerLines(int $storeId): array
    {
        $listings = $this->inStockListings(storeId: $storeId)->shuffle();
        $available = $listings->take(rand(1, $listings->count()))->map(fn (PharmacyStoreItem $listing) => $this->line(listing: $listing))->values()->all();
        $unavailable = collect(Arr::random(self::TYPED_MEDICINES, rand(0, 2)))->map(fn ($name) => [
            'name' => $name,
            'alternatives' => rand(0, 1) ? [$this->line(listing: $listings->random())] : [],
        ])->values()->all();

        return [$available, $unavailable];
    }

    private function line(PharmacyStoreItem $listing): array
    {
        $variation = collect($listing->variations ?? [])->first(fn ($variation) => ($variation['stock'] ?? 0) > 0);
        $stock = (int) ($variation['stock'] ?? $listing->stock);

        return [
            'item_id' => $listing->item_id,
            'variant' => $variation['type'] ?? null,
            'quantity' => rand(1, max(1, min($stock, 3))),
        ];
    }
}
