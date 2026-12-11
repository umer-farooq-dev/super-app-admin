<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The public sign-up forms (2026-11-19): the profile photo box is truly 1:1
 * (.upload-area--square in landing.css), and the delivery man and rider identity images use the
 * shared uploader (partials/_reg-identity-uploader) with the photo uploader's placeholder.
 */
class RegistrationImageUploaderTest extends TestCase
{
    public function test_delivery_man_and_rider_forms_use_the_square_photo_and_shared_identity_uploader(): void
    {
        foreach (['deliveryman.create', 'rider.create'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();

            $this->assertStringContainsString('upload-area upload-area--square', $html, $route);
            $this->assertStringContainsString('class="row reg-identity-uploader" id="coba"', $html, $route);
            $this->assertStringContainsString('<template id="regIdentityPlaceholder">', $html, $route);
            $this->assertSame(1, substr_count($html, 'spartanMultiImagePicker('), $route.': one picker setup');
        }
    }

    public function test_the_vendor_form_uses_the_same_square_photo_box(): void
    {
        $this->get(route('restaurant.create'))->assertOk()
            ->assertSee('upload-area upload-area--square', false);
    }
}
