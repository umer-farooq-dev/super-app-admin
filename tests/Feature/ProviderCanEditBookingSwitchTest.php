<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreConfig;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Service\Entities\ServiceBooking;
use ReflectionClass;
use Tests\TestCase;

class ProviderCanEditBookingSwitchTest extends TestCase
{
    use DatabaseTransactions;

    private function pendingBookingFor(bool $providerMayEdit): ServiceBooking
    {
        $store = new Store(['id' => 1]);
        $store->setRelation('storeConfig', new StoreConfig(['can_edit_booking' => $providerMayEdit]));

        $booking = new ServiceBooking([
            'booking_type' => 'regular', 'is_custom' => 0, 'is_campaign' => 0,
            'booking_status' => 'pending', 'payment_status' => 'unpaid',
            'partially_paid_amount' => 0, 'provider_id' => 1,
        ]);
        $booking->setRelation('provider', $store);

        return $booking;
    }

    private function globalSwitch(bool $on): void
    {
        $settings = new ReflectionClass(\Modules\Service\Services\ServiceSettings::class);
        $cache = $settings->getProperty('cache');
        $cache->setValue(null, ['service_provider_can_edit_booking' => $on ? 1 : 0]);
        $settings->getProperty('loaded')->setValue(null, true);
    }

    protected function tearDown(): void
    {
        (new ReflectionClass(\Modules\Service\Services\ServiceSettings::class))->getProperty('cache')->setValue(null, []);
        (new ReflectionClass(\Modules\Service\Services\ServiceSettings::class))->getProperty('loaded')->setValue(null, false);
        parent::tearDown();
    }

    public function test_the_provider_panel_cannot_edit_when_the_providers_own_switch_is_off(): void
    {
        $this->globalSwitch(true);

        $this->assertFalse($this->pendingBookingFor(false)->isEditable(true));
        $this->assertNotNull($this->pendingBookingFor(false)->editBlockReason(true));
    }

    public function test_the_provider_panel_can_edit_when_both_switches_are_on(): void
    {
        $this->globalSwitch(true);

        $this->assertTrue($this->pendingBookingFor(true)->isEditable(true));
    }

    public function test_the_admin_panel_ignores_the_providers_switch(): void
    {
        $this->globalSwitch(true);

        $this->assertTrue($this->pendingBookingFor(false)->isEditable());
    }

    public function test_the_global_switch_still_blocks_the_provider_panel(): void
    {
        $this->globalSwitch(false);

        $this->assertFalse($this->pendingBookingFor(true)->isEditable(true));
    }
}
