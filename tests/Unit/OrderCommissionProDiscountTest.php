<?php

namespace Tests\Unit;

use App\Traits\Order\OrderCommissionTrait;
use PHPUnit\Framework\TestCase;

class OrderCommissionProDiscountTest extends TestCase
{
    public function test_pro_discount_is_not_reconstructed_as_admin_commission(): void
    {
        $calculator = new class
        {
            use OrderCommissionTrait;
        };

        $order = (object) [
            'order_amount' => 44.76,
            'dm_tips' => 0,
            'delivery_charge' => 0,
            'extra_packaging_amount' => 0,
            'coupon_discount_amount' => 10.35,
            'store_discount_amount' => 2.30,
            'ref_bonus_amount' => 0,
            'flash_admin_discount_amount' => 0,
            'flash_store_discount_amount' => 0,
            'extra_discount_amount' => 0,
        ];

        $transaction = (object) [
            'order' => $order,
            'admin_commission' => 9.65,
            'admin_expense' => 11.178,
            'delivery_fee_comission' => 0,
            'additional_charge' => 20,
            'tax' => 0,
            'extra_packaging_amount' => 0,
            'pro_discount' => 0.828,
        ];

        $details = $calculator->originalAdminCommissionDetails($transaction);

        $this->assertEqualsWithDelta(0, $details['original_admin_commission'], 0.000001);
    }
}
