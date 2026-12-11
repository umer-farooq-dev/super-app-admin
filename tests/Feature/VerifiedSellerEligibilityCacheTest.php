<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Services\Store\StoreService;
use App\Support\Cache\ApiCache;
use Illuminate\Cache\ArrayStore;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Tests\TestCase;

/**
 * The verified-seller recommendation aggregates every order and review of the candidate stores,
 * which timed the admin store list out on large data. The list screens therefore never wait for
 * it: a miss answers empty and builds after the response. "Give the badge to all" acts on the
 * list, so it passes waitForResult and must get the same answer the deferred build caches.
 *
 * Runs on the array cache phpunit.xml sets, so the database is only read. On a dataset where no
 * store qualifies the equality checks compare empty with empty; the deferral counts still prove
 * the deferred build lands under the key that is read.
 */
class VerifiedSellerEligibilityCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // flush() empties the whole store: only ever do that to the per-test array cache, never to
        // a shared file or database cache an env override might point it at.
        if (! ApiCache::store()->getStore() instanceof ArrayStore) {
            $this->markTestSkipped('needs the array cache store that phpunit.xml sets');
        }

        ApiCache::flush();
    }

    public function test_a_miss_answers_empty_and_the_deferred_build_matches_a_waited_one(): void
    {
        $moduleId = $this->moduleId();
        $service = app(StoreService::class);
        $deferred = app(DeferredCallbackCollection::class);

        $this->assertSame(0, $service->getVerifiedSellerEligibleStores(countOnly: true, moduleId: $moduleId));
        $this->assertSame([], $service->getVerifiedSellerEligibleStores(countOnly: false, moduleId: $moduleId)->all());
        $this->assertGreaterThanOrEqual(2, count($deferred), 'each miss should defer its build');

        $deferred->invoke();

        $builtCount = $service->getVerifiedSellerEligibleStores(countOnly: true, moduleId: $moduleId);
        $builtList = $service->getVerifiedSellerEligibleStores(countOnly: false, moduleId: $moduleId);
        $this->assertSame(0, count($deferred), 'a fresh value must not defer again');

        // Computed inline on an empty cache: the same rows the deferred build stored.
        ApiCache::flush();
        $waitedCount = $service->getVerifiedSellerEligibleStores(countOnly: true, moduleId: $moduleId, waitForResult: true);
        $waitedList = $service->getVerifiedSellerEligibleStores(countOnly: false, moduleId: $moduleId, waitForResult: true);

        $this->assertSame($waitedCount, $builtCount);
        $this->assertSame($waitedList->pluck('id')->all(), $builtList->pluck('id')->all());
        $this->assertSame($waitedCount, $waitedList->count());
        $this->assertSame(0, count($deferred), 'waitForResult must not defer');
    }

    public function test_providers_follow_the_same_rule(): void
    {
        $moduleId = $this->moduleId();
        $service = app(StoreService::class);
        $deferred = app(DeferredCallbackCollection::class);

        $this->assertSame(0, $service->getVerifiedSellerEligibleProviders(countOnly: true, moduleId: $moduleId));

        $deferred->invoke();
        $built = $service->getVerifiedSellerEligibleProviders(countOnly: true, moduleId: $moduleId);

        ApiCache::flush();
        $this->assertSame($service->getVerifiedSellerEligibleProviders(countOnly: true, moduleId: $moduleId, waitForResult: true), $built);
    }

    private function moduleId(): string
    {
        $moduleId = Store::withoutGlobalScopes()->whereNotNull('module_id')->orderBy('id')->value('module_id')
            ?? $this->markTestSkipped('needs a store with a module');

        return (string) $moduleId;
    }
}
