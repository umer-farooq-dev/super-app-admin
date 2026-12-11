<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class VendorOrderCancellationReasonUiTest extends TestCase
{
    public function test_cancel_reason_dropdown_is_attached_to_the_sweetalert_popup(): void
    {
        $script = file_get_contents(
            dirname(__DIR__, 2).'/public/assets/admin/js/view-pages/order-edit-offcanvas.js'
        );

        $this->assertStringContainsString("\$popup.find('#reason').select2({", $script);
        $this->assertStringContainsString('dropdownParent: $popup', $script);
    }

    public function test_cancel_reason_is_safely_encoded_in_the_status_url(): void
    {
        $script = file_get_contents(
            dirname(__DIR__, 2).'/public/assets/admin/js/view-pages/order-edit-offcanvas.js'
        );

        $this->assertStringContainsString("'&reason=' + encodeURIComponent(reason)", $script);
    }
}
