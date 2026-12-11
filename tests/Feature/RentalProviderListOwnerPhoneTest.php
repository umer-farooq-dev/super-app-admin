<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * QA Admin Issues row 47: the providers list printed the provider's own phone under "Owner
 * information" instead of the owner's.
 */
class RentalProviderListOwnerPhoneTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    public function test_owner_information_shows_the_owners_phone_not_the_providers(): void
    {
        $this->buildRentalFixtures();
        $vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        DB::table('vendors')->where('id', $vendorId)->update(['phone' => '+15550001111']);
        DB::table('stores')->where('id', $this->storeId)->update(['phone' => '+15559992222']);

        $html = $this->actingAsRentalAdmin()->get(route('admin.rental.provider.list'))->assertOk()->getContent();

        $this->assertStringContainsString('tel:+15550001111', $html);
        $this->assertStringNotContainsString('tel:+15559992222', $html);
    }
}
