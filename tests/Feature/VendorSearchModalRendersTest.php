<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The global search modal (#staticBackdrop) is the one piece of markup both headers' search
 * buttons target -- `_header.blade.php` (classic) and `_header_v2.blade.php` (the Business level
 * and the opt-in new chrome). It used to live inside `_header.blade.php` alone.
 *
 * At the Business level (settled 2026-10-18) `_header.blade.php` is never included at all -- only
 * `_header_v2` and `_sidebar_business` render -- so the modal's markup never reached the page.
 * Clicking the search button there did nothing: `data-toggle="modal" data-target="#staticBackdrop"`
 * had no element to open. The include moved to app.blade.php, rendered once regardless of which
 * header(s) are on the page.
 */
class VendorSearchModalRendersTest extends TestCase
{
    use DatabaseTransactions;

    private function loggedInVendor(): Vendor
    {
        $vendor = Vendor::whereHas('stores', fn ($q) => $q->where('approval_status', 'approved'))->first();

        if (! $vendor) {
            $this->markTestSkipped('dataset needs a vendor with an approved store');
        }

        return $vendor;
    }

    /** VendorMiddleware logs the session out unless this matches -- set it the way login does. */
    private function withLogin(Vendor $vendor): self
    {
        $this->actingAs($vendor, 'vendor');
        session(['login_remember_token' => $vendor->login_remember_token]);

        return $this;
    }

    public function test_the_modal_renders_at_the_business_level(): void
    {
        $vendor = $this->loggedInVendor();

        $response = $this->withLogin($vendor)->get('/vendor-panel/business');

        $response->assertOk();
        $response->assertSeeInOrder(['id="staticBackdrop"'], false);
        $this->assertSame(
            1,
            substr_count($response->getContent(), 'id="staticBackdrop"'),
            'the modal must appear exactly once -- the Business page has no second header to duplicate it'
        );
    }

    public function test_the_modal_still_renders_once_at_the_store_level(): void
    {
        $vendor = $this->loggedInVendor();
        $store = Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->where('approval_status', 'approved')->first();

        $this->withLogin($vendor)->get('/vendor-panel/switch/'.$store->id);
        $response = $this->get('/vendor-panel/');

        $response->assertOk();
        $this->assertSame(
            1,
            substr_count($response->getContent(), 'id="staticBackdrop"'),
            'a store page can render both headers (classic + v2 chrome) -- the modal must still appear once, not twice'
        );
    }
}
