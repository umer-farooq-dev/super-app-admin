<?php

namespace Tests\Feature;

use Tests\TestCase;

class VendorSubscriptionPlanCardLayoutTest extends TestCase
{
    public function test_selected_plan_comparison_cards_match_the_choose_plan_cards(): void
    {
        $view = file_get_contents(resource_path('views/vendor-views/subscription/subscriber/partials/_package_selected.blade.php'));
        $card = file_get_contents(resource_path('views/vendor-views/subscription/subscriber/partials/_comparison_package_card.blade.php'));
        $styles = file_get_contents(public_path('assets/admin/css/view-pages/subscriber-detail.css'));

        $this->assertStringContainsString('class="subscription-plan-checkout spm"', $view);
        $this->assertStringContainsString('subscription-plan-checkout__plans', $view);
        $this->assertStringNotContainsString('__plan-item', $view);
        $this->assertStringContainsString('class="spm-plan is-{{ $comparison_state }}"', $card);
        $this->assertStringContainsString('spm-plan__features', $card);
        $this->assertStringContainsString('comparison_package->max_order', $card);
        $this->assertStringContainsString('comparison_package->max_product', $card);
        $this->assertStringContainsString("translate('Selected plan')", $card);
        $this->assertMatchesRegularExpression(
            '/\.subscription-plan-checkout \.subscription-plan-checkout__plans\s*\{[^}]*display:\s*flex;[^}]*inline-size:\s*100%;/s',
            $styles
        );
        $this->assertMatchesRegularExpression(
            '/\.subscription-plan-checkout \.subscription-plan-checkout__plans \.spm-plan\s*\{[^}]*flex:\s*1 1 14\.5rem;[^}]*max-inline-size:\s*20rem;/s',
            $styles
        );
        $this->assertStringContainsString('grid-template-columns: repeat(auto-fit, minmax(14.5rem, 1fr));', $styles);
        $this->assertStringContainsString('.spm .spm-plan.is-selected {', $styles);
    }
}
