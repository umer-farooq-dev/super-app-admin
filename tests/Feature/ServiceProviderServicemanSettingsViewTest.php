<?php

namespace Tests\Feature;

use Tests\TestCase;

class ServiceProviderServicemanSettingsViewTest extends TestCase
{
    public function test_provider_place_setting_keeps_its_explanation_beside_the_toggle(): void
    {
        $view = file_get_contents(base_path('Modules/Service/Resources/views/admin/business-settings/provider-serviceman.blade.php'));
        $title = "Service at provider\\'s place";
        $explanation = 'Providers choose where they offer a service, so customers can book at their location.';
        $toggle = 'id="service_at_provider_place"';

        $this->assertStringContainsString('tps-toggle-row__title d-block mb-1', $view);
        $this->assertStringContainsString($title, $view);
        $this->assertStringContainsString($explanation, $view);
        $this->assertStringContainsString($toggle, $view);
        $this->assertLessThan(strpos($view, $explanation), strpos($view, $title));
        $this->assertLessThan(strpos($view, $toggle), strpos($view, $explanation));
    }
}
