<?php

namespace Tests\Unit;

use App\Models\AdditionalDeliveryCharge;
use App\Models\ModuleZoneDeliveryOption;
use App\Services\Zone\AdditionalDeliveryChargeService;
use App\Services\Zone\ModuleZoneService;
use App\Traits\Order\POSDeliveryTypeTrait;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Placing a POS order with "Slightly Delay" picked (2026-11-22). applySaverToOrder() read an
 * undefined $pivot for the charge floor, so the admin POS order failed with an error for this
 * one delivery type; Express returns before that line and was unaffected.
 */
class PosSlightlyDelayOrderTest extends TestCase
{
    use DatabaseTransactions;

    private int $zoneId;

    private int $moduleId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (DB::table('zones')->orderBy('id')->pluck('id') as $zoneId) {
            $connected = app(ModuleZoneService::class)->connectedModuleIds($zoneId);
            if ($connected !== []) {
                $this->zoneId = (int) $zoneId;
                $this->moduleId = (int) $connected[0];
                break;
            }
        }

        if (! isset($this->zoneId)) {
            $this->markTestSkipped('no zone on this install has a connected module');
        }

        $service = app(AdditionalDeliveryChargeService::class);
        $service->forgetActive();
        AdditionalDeliveryCharge::where('zone_id', $this->zoneId)->each(fn ($s) => $service->delete($s->id));
        $service->create([
            'zone_id' => $this->zoneId,
            'module_ids' => [$this->moduleId],
            'vehicle_ids' => [],
            'express_extra_charge' => 5,
            'express_reduce_delivery_time' => 10,
            'express_reduce_delivery_time_unit' => 'min',
            'delay_reduce_charge' => 3,
            'delay_add_delivery_time' => 15,
            'delay_add_delivery_time_unit' => 'min',
        ]);
    }

    public function test_slightly_delay_reduces_the_order_instead_of_failing(): void
    {
        session()->put('delivery_type', ModuleZoneDeliveryOption::TYPE_SLIGHTLY_DELAY);
        $order = (object) ['order_amount' => 1000.0];

        // A base fee far above any floor, so the full 3 off applies.
        $this->placer()->applySaverToOrder($order, $this->moduleId, $this->zoneId, 1000.0, false);

        $this->assertSame(ModuleZoneDeliveryOption::TYPE_SLIGHTLY_DELAY, $order->delivery_type);
        $this->assertEquals(3.0, $order->delivery_type_charge);
        $this->assertEquals(997.0, $order->order_amount);
    }

    public function test_express_still_adds_its_charge(): void
    {
        session()->put('delivery_type', ModuleZoneDeliveryOption::TYPE_EXPRESS);
        $order = (object) ['order_amount' => 1000.0];

        $this->placer()->applySaverToOrder($order, $this->moduleId, $this->zoneId, 1000.0, false);

        $this->assertSame(ModuleZoneDeliveryOption::TYPE_EXPRESS, $order->delivery_type);
        $this->assertEquals(1005.0, $order->order_amount);
    }

    private function placer(): object
    {
        return new class {
            use POSDeliveryTypeTrait;
        };
    }
}
