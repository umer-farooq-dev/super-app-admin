<?php

namespace Tests\Feature;

use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Modules\AI\app\Agents\AiResponseContext;
use Modules\AI\app\Agents\Tools\GetPlatformStatsTool;
use Modules\AI\app\Agents\Tools\GetStoreDetailsTool;
use Tests\TestCase;

/** A store the admin has switched off is not one the assistant may describe or recommend. */
class AiStoreVisibilityToolsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_store_details_treat_a_disabled_store_as_not_found(): void
    {
        $store = Store::where('status', 1)->first();

        if (! $store) {
            $this->markTestSkipped('needs an active store');
        }

        DB::table('stores')->where('id', $store->id)->update(['status' => 0]);

        $context = new AiResponseContext;
        $reply = (new GetStoreDetailsTool($context))->handle(new Request(['store_id' => $store->id]));

        $this->assertSame("Store #{$store->id} not found.", $reply);
        $this->assertSame([], $context->getStores());
    }

    public function test_store_details_describe_an_active_store(): void
    {
        $store = Store::where('status', 1)->first();

        if (! $store) {
            $this->markTestSkipped('needs an active store');
        }

        $context = new AiResponseContext;
        (new GetStoreDetailsTool($context))->handle(new Request(['store_id' => $store->id]));

        $this->assertSame($store->id, $context->getStores()[0]['id'] ?? null);
    }

    public function test_top_stores_name_only_active_stores(): void
    {
        $order = DB::table('orders')->whereNotNull('store_id')->first();
        $stores = Store::where('status', 1)->orderBy('id')->limit(2)->get();

        if (! $order || $stores->count() < 2) {
            $this->markTestSkipped('needs an order to copy and two active stores');
        }

        [$active, $disabled] = [$stores[0], $stores[1]];
        DB::table('stores')->where('id', $disabled->id)->update(['status' => 0]);

        // A module of its own keeps both the other orders and the stats cache out of the count.
        $moduleId = DB::table('modules')->insertGetId([
            'module_name' => 'zz-ai-stats-'.uniqid(), 'module_type' => 'grocery', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $copy = function (int $storeId) use ($order, $moduleId): void {
            $row = (array) $order;
            unset($row['id']);
            DB::table('orders')->insert(array_merge($row, [
                'store_id' => $storeId, 'module_id' => $moduleId, 'order_status' => 'delivered',
                'created_at' => now(), 'updated_at' => now(),
            ]));
        };

        foreach (range(1, 2) as $ignored) {
            $copy($active->id);
        }
        foreach (range(1, 5) as $ignored) {
            $copy($disabled->id);
        }

        $reply = (new GetPlatformStatsTool(new AiResponseContext, $moduleId))
            ->handle(new Request(['metric' => 'stores']));

        $this->assertStringContainsString($active->name.' (2 orders)', $reply);
        $this->assertStringNotContainsString('(5 orders)', $reply);
    }
}
