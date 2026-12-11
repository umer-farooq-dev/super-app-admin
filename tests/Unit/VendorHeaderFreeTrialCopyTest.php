<?php

namespace Tests\Unit;

use App\Services\Vendor\VendorHeaderService;
use Tests\TestCase;

class VendorHeaderFreeTrialCopyTest extends TestCase
{
    private function copyFor(?string $moduleType): array
    {
        $store = $moduleType === null ? null : (object) ['module_type' => $moduleType];
        $method = new \ReflectionMethod(VendorHeaderService::class, 'freeTrialCopy');

        return $method->invoke(app(VendorHeaderService::class), $store);
    }

    public function test_each_store_type_gets_its_own_free_trial_text(): void
    {
        $this->assertStringContainsString('restaurant', $this->copyFor('food')['freeTrialTitle']);
        $this->assertStringContainsString('grocery', $this->copyFor('grocery')['freeTrialTitle']);
        $this->assertStringContainsString('pharmacy', $this->copyFor('pharmacy')['freeTrialTitle']);
        $this->assertStringContainsString('online shop', $this->copyFor('ecommerce')['freeTrialTitle']);
        $this->assertStringContainsString('rental', $this->copyFor('rental')['freeTrialTitle']);
    }

    public function test_service_and_unknown_types_keep_the_generic_text(): void
    {
        foreach (['service', 'parcel', null] as $type) {
            $copy = $this->copyFor($type);
            $this->assertStringContainsString('on demand service business', $copy['freeTrialTitle']);
            $this->assertStringContainsString('on demand business', $copy['freeTrialText']);
        }
    }
}
