<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Services\Payment\SubscriptionTransactionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A plan invoice names the STORE it was issued to.
 *
 * The block under "Invoice" was labelled "Store owner" and printed the vendor's personal name. A
 * vendor can own several stores and the invoice is for one of them's plan (`transaction->store`), so
 * the owner's name says nothing about which store was billed -- QA asked for the store's name (the
 * same complaint as the mail that greeted a vendor by the wrong name).
 *
 * Three controllers render this one view (the public link, the admin and the vendor), so rendering it
 * directly covers all three.
 */
class SubscriptionInvoiceStoreNameTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Loaded through the same service methods the vendor and the admin download use, so it renders
     * the data exactly as they hand it over. (Not a lazy-loading check: a single record loaded by
     * `find()` does not trip the prevention, so `store->name` reading its translations costs one
     * query either way.)
     *
     * @dataProvider loaders
     */
    public function test_the_invoice_names_the_store_not_its_owner(string $loader): void
    {
        $id = DB::table('subscription_transactions as t')
            ->join('stores as s', 's.id', '=', 't.store_id')
            ->join('vendors as v', 'v.id', '=', 's.vendor_id')
            ->whereRaw("TRIM(s.name) <> ''")
            ->whereRaw("TRIM(CONCAT(v.f_name, ' ', v.l_name)) <> TRIM(s.name)")
            ->orderByDesc('t.id')->value('t.id');

        if (! $id) {
            $this->markTestSkipped('dataset needs a plan transaction whose store name differs from its owner name');
        }

        $transaction = app(SubscriptionTransactionService::class)->{$loader}($id);

        $html = view('subscription-invoice', [
            'transaction' => $transaction,
            'BusinessData' => Helpers::get_business_settings_many(['admin_commission', 'business_name', 'address', 'phone', 'logo', 'email_address']),
            'logo' => BusinessSetting::where('key', 'logo')->first(),
        ])->render();

        $owner = trim($transaction->store->vendor->f_name.' '.$transaction->store->vendor->l_name);

        $this->assertStringContainsString('Store name', $html);
        $this->assertStringContainsString(e($transaction->store->name), $html, 'the store the plan belongs to');
        $this->assertStringNotContainsString('Store owner', $html, 'the old label must be gone');
        $this->assertStringNotContainsString(e($owner), $html, "the owner's personal name is not what the invoice shows");
    }

    public static function loaders(): array
    {
        return [
            'the vendor download' => ['findForInvoice'],
            'the admin download' => ['adminFindForInvoice'],
        ];
    }
}
