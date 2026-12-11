<?php

namespace Tests\Feature;

use App\Http\Requests\Vendor\Prescription\PrescriptionOfferRequest;
use App\Models\PrescriptionOffer;
use App\Models\PrescriptionOfferItem;
use App\Models\PrescriptionRequest;
use App\Services\Prescription\PrescriptionOfferService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An unavailable medicine in a prescription offer lost the variant the vendor picked: the
 * builder did not send it and PrescriptionOfferRequest::unavailable() rebuilt the line without
 * it, so the line was saved with no variant and priced at the listing's base price.
 */
class PrescriptionOfferUnavailableVariantTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_request_keeps_an_unavailable_lines_variant(): void
    {
        $request = PrescriptionOfferRequest::create('/', 'POST', [
            'unavailable' => [
                ['item_id' => '620', 'variant' => 'pharma1-type2', 'alternatives' => []],
                ['item_id' => '620', 'variant' => '', 'alternatives' => []],
                ['item_id' => null, 'variant' => 'ignored', 'name' => 'Typed medicine', 'alternatives' => []],
            ],
        ]);

        $lines = $request->unavailable();

        $this->assertSame('pharma1-type2', $lines[0]['variant']);
        $this->assertNull($lines[1]['variant'], 'an empty variant means none');
        $this->assertNull($lines[2]['variant'], 'a typed-in medicine has no listing, so no variant');
    }

    public function test_an_unavailable_line_is_saved_with_its_variant_and_variant_price(): void
    {
        // Store 2 lists item 620 (Tufnil) at a base price of 30, with pharma1-type2 at 35.
        $listing = DB::table('pharmacy_store_items')->where('store_id', 2)->where('item_id', 620)->first();
        $prescriptionRequestId = PrescriptionRequest::query()->value('id');

        if (! $listing || ! $prescriptionRequestId || ! str_contains((string) $listing->variations, 'pharma1-type2')) {
            $this->markTestSkipped('needs store 2 listing item 620 with a pharma1-type2 variant');
        }

        $variantPrice = (float) collect(json_decode($listing->variations, true))->firstWhere('type', 'pharma1-type2')['price'];
        $this->assertNotEquals((float) $listing->price, $variantPrice, 'fixture must price the variant differently from the base');

        $line = PrescriptionOfferRequest::create('/', 'POST', [
            'unavailable' => [['item_id' => 620, 'variant' => 'pharma1-type2', 'alternatives' => []]],
        ])->unavailable()[0];

        $offer = PrescriptionOffer::create([
            'prescription_request_id' => $prescriptionRequestId,
            'store_id' => 2,
            'status' => PrescriptionOffer::STATUS_SUBMITTED,
            'stock_reserved' => false,
        ]);

        $createLine = new \ReflectionMethod(PrescriptionOfferService::class, 'createLine');
        $saved = $createLine->invoke(app(PrescriptionOfferService::class), $offer, PrescriptionOfferItem::TYPE_UNAVAILABLE, $line);

        $this->assertSame('pharma1-type2', $saved->fresh()->variant);
        $this->assertEquals($variantPrice, (float) $saved->fresh()->price);
    }

    // The medicine picker showed only the base price while the offer charges the discounted one.
    public function test_the_medicine_picker_shows_the_discounted_price(): void
    {
        $item = \App\Models\Item::storelessQuery()->whereNotNull('id')->first() ?? $this->markTestSkipped('needs a pharmacy medicine');

        $listing = new \App\Models\PharmacyStoreItem;
        $listing->forceFill(['item_id' => $item->id, 'price' => 100, 'stock' => 5, 'discount' => 10, 'discount_type' => 'percent', 'variations' => [
            ['type' => 'small', 'price' => 200, 'stock' => 3],
        ]]);
        $listing->setRelation('item', $item->load(['unit', 'pharmacy_item_details', 'generic']));

        $plain = clone $listing;
        $plain->forceFill(['discount' => 0, 'variations' => []]);

        $rows = (new \ReflectionMethod(PrescriptionOfferService::class, 'medicineRows'))
            ->invoke(app(PrescriptionOfferService::class), collect([$listing, $plain]));

        $this->assertSame(180.0, $rows[0]['discounted_price'], 'the variant price, less the 10% discount');
        $this->assertSame(\App\CentralLogics\Helpers::format_currency(180), $rows[0]['discounted_price_label']);
        $this->assertSame(100.0, $rows[1]['discounted_price']);
        $this->assertNull($rows[1]['discounted_price_label'], 'no discount, so only the base price shows');
    }
}
