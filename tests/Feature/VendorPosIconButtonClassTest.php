<?php

namespace Tests\Feature;

use Tests\TestCase;

// style.css gives every `button[class*="btn--"]` white text, 9px 24px padding and a border, so a POS icon
// button whose class contained "btn--" lost its pencil and grew into an empty box.
class VendorPosIconButtonClassTest extends TestCase
{
    public function test_the_cart_icon_buttons_use_a_class_that_style_css_does_not_restyle(): void
    {
        $cart = file_get_contents(resource_path('views/vendor-views/pos/_cart.blade.php'));
        $css = file_get_contents(public_path('assets/admin/css/view-pages/pos.css'));

        preg_match_all('/<button[^>]*class="([^"]*pos-icon-btn[^"]*)"/', $cart, $matches);
        $this->assertNotEmpty($matches[1]);

        foreach ($matches[1] as $classes) {
            $this->assertStringNotContainsString('btn--', $classes);
            foreach (explode(' ', $classes) as $class) {
                $this->assertStringContainsString('.'.$class, $css, "{$class} has no rule in pos.css");
            }
        }
    }
}
