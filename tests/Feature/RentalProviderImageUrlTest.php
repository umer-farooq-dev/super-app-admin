<?php

namespace Tests\Feature;

use App\Support\Cache\ApiCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The customer vehicle lists loaded the provider with `id,name,address,tax` only, so `logo` and
 * `cover_photo` were never read and `provider.logo_full_url` was always null (11 Nov 2026).
 */
class RentalProviderImageUrlTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private string $logo;

    private string $cover;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        $this->setPrices([['driver', 'hourly', 20]]);

        Storage::fake('public');
        $this->logo = 'logo-'.Str::random(8).'.png';
        $this->cover = 'cover-'.Str::random(8).'.png';
        Storage::disk('public')->put('store/'.$this->logo, 'x');
        Storage::disk('public')->put('store/cover/'.$this->cover, 'x');
        DB::table('stores')->where('id', $this->storeId)->update(['logo' => $this->logo, 'cover_photo' => $this->cover]);

        ApiCache::bust(...ApiCache::tagsFor('api.rental_top_rated'));
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    private function assertProviderImages(?array $provider, string $where): void
    {
        $this->assertNotNull($provider, $where.': provider missing');
        $this->assertStringEndsWith('/store/'.$this->logo, (string) $provider['logo_full_url'], $where.': logo');
        $this->assertStringEndsWith('/store/cover/'.$this->cover, (string) $provider['cover_photo_full_url'], $where.': cover');
    }

    public function test_top_rated_and_search_return_the_provider_logo_and_cover(): void
    {
        foreach ([
            'top-rated' => '/api/v1/rental/vehicle/top-rated?offset=1&limit=50',
            'search' => '/api/v1/rental/vehicle/search?driven_by=driver&trip_type=hourly&offset=1&limit=50',
        ] as $where => $url) {
            $vehicle = collect($this->getJson($url, $this->headers())->assertOk()->json('content.data'))
                ->firstWhere('id', $this->vehicleId);

            $this->assertProviderImages($vehicle['provider'] ?? null, $where);
        }
    }
}
