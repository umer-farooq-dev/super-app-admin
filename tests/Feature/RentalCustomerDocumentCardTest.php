<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMNode;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The admin Customer Details "Necessary identity document" card per Figma 28932:5519 (label and
 * value on one line, date-only expiry; badges, downloads and footnote kept, OQ20). The card sits in
 * the 1/3 side column, so each document is one full-width row with its files stacked under the
 * text (run 20261115, row 14), not the original 7/5 split. And
 * the OQ16 number labels "License number" / "NID number" on the card and in the trip drawer.
 */
class RentalCustomerDocumentCardTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private const HEADING = 'Necessary identity document';

    private const FOOTNOTE = 'The customer adds and updates these from the app or website.';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->buildRentalFixtures();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function customer(): User
    {
        return User::forceCreate(['f_name' => 'Card', 'l_name' => 'Doc', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'card-'.Str::random(6).'@example.com', 'password' => bcrypt('secret')]);
    }

    /** A document row whose files really exist, so each one gets its thumbnail and download link. */
    private function document(User $user, string $type, string $number, string $expiry, string $status = 'pending'): array
    {
        $files = [$type.'-front.png', $type.'-back.png'];
        foreach ($files as $name) {
            Storage::disk('public')->put('rental-customer-document/'.$name, 'x');
        }
        DB::table('rental_customer_documents')->insert([
            'user_id' => $user->id, 'type' => $type, 'number' => $number, 'expiry_date' => $expiry,
            'images' => json_encode(array_map(fn ($name) => ['name' => $name, 'type' => 'image'], $files)),
            'storage' => 'public', 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $files;
    }

    /** The last rendered customer page, for the DOM checks. */
    private string $page = '';

    /** Just the card: from its heading to the first script after it. */
    private function card(User $user): string
    {
        $html = $this->page = $this->actingAsRentalAdmin()
            ->get(route('admin.users.customer.rental.view', ['user_id' => $user->id, 'module' => true]))
            ->assertOk()->getContent();
        $start = strpos($html, self::HEADING);
        $this->assertNotFalse($start, 'The documents card is missing.');
        $end = strpos($html, '<script', $start);

        return substr($html, $start, $end === false ? null : $end - $start);
    }

    /** A label in a text-nowrap element and its value in the same row: no block element between them. */
    private function assertOneLine(string $html, string $label, string $value, string $message = ''): void
    {
        $pattern = '/text-nowrap[^>]*>\s*'.preg_quote(e($label), '/').'\s*<\/[a-z]+>(?:(?!<(?:div|dl|dt|dd|br|p|tr|li)\b).)*?>\s*:?\s*'
            .preg_quote(e($value), '/').'\s*<\//s';
        $this->assertMatchesRegularExpression($pattern, $html, $message ?: "'$label' and '$value' are not on one line.");
    }

    private function ancestorCol12(DOMXPath $xp, DOMNode $node, bool $self = true): ?DOMNode
    {
        $axis = $self ? 'ancestor-or-self' : 'ancestor';

        return $xp->query("{$axis}::*[contains(concat(' ', normalize-space(@class), ' '), ' col-12 ')][1]", $node)->item(0);
    }

    private function isInside(DOMNode $inner, DOMNode $outer): bool
    {
        for ($node = $inner->parentNode; $node; $node = $node->parentNode) {
            if ($node->isSameNode($outer)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One document per row, files under the text (Q2 = (b), run 20261115): the box, the text block
     * and the files block are each col-12, the files follow the text, and nothing in the card is
     * still split side by side. $documents is [number label, first downloaded file name] per document.
     *
     * @param  list<array{0: string, 1: string}>  $documents
     */
    private function assertStacked(string $card, array $documents): void
    {
        $bounded = substr($card, 0, ($end = strpos($card, self::FOOTNOTE)) === false ? null : $end + strlen(self::FOOTNOTE));
        foreach (['col-sm-7', 'col-sm-5', 'col-lg-6', 'col-sm-6'] as $sideBySide) {
            $this->assertFalse(str_contains($bounded, $sideBySide), "$sideBySide is a viewport split that breaks in the 1/3 column");
        }
        $this->assertTrue(str_contains($bounded, 'text-nowrap'), 'labels keep text-nowrap');
        $this->assertTrue(str_contains($bounded, 'text-break'), 'values keep text-break');

        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$this->page);
        libxml_clear_errors();
        $xp = new DOMXPath($dom);
        $order = iterator_to_array($xp->query('//*'), false);
        $position = fn (DOMNode $node) => array_search($node, $order, true);

        $boxes = [];
        foreach ($documents as [$label, $file]) {
            $labelNode = $xp->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' text-nowrap ')][normalize-space(.)='{$label}']")->item(0);
            $link = $xp->query("//a[@download='{$file}']")->item(0);
            $this->assertNotNull($labelNode, "label '$label' is missing");
            $this->assertNotNull($link, "download link for $file is missing");

            $text = $this->ancestorCol12($xp, $labelNode);
            $files = $this->ancestorCol12($xp, $link);
            $this->assertNotNull($text, "$label: the text block is not a col-12");
            $this->assertNotNull($files, "$label: the files block is not a col-12");
            $this->assertFalse($text->isSameNode($files), "$label: text and files must be separate col-12 blocks");
            $this->assertFalse($this->isInside($files, $text) || $this->isInside($text, $files), "$label: the files block must not nest the text block or the reverse");
            $this->assertGreaterThan($position($text), $position($files), "$label: the files come after the text");

            $box = $this->ancestorCol12($xp, $text, false);
            $this->assertNotNull($box, "$label: the document box is not a col-12");
            $this->assertTrue($this->isInside($files, $box), "$label: text and files belong to the same document box");
            foreach ($boxes as $other) {
                $this->assertFalse($other->isSameNode($box), "$label: two documents share one row");
            }
            $boxes[] = $box;
        }
    }

    // AC34: layout per Figma 5519, for licence and NID, with badges, downloads and footnote kept.
    public function test_customer_page_document_card_follows_figma(): void
    {
        $user = $this->customer();
        $licenceFiles = $this->document($user, 'driving_license', 'DL-123456', '2031-07-11');
        $nidFiles = $this->document($user, 'national_id', 'NID-987654', '2032-01-05');

        $card = $this->card($user);

        // One document per row with its files under the text, and no one-word-wide dl columns.
        $this->assertStacked($card, [['License number', $licenceFiles[0]], ['NID number', $nidFiles[0]]]);
        $this->assertStringNotContainsString('col-sm-6', $card);
        $this->assertDoesNotMatchRegularExpression('/<dt class="col-6/', $card);

        // Titles are the type names, unchanged.
        $this->assertStringContainsString('Driving license', $card);
        $this->assertStringContainsString('National ID', $card);

        // Label and value on one line; expiry is date only (d M Y), no time part.
        $this->assertOneLine($card, 'License number', 'DL-123456');
        $this->assertOneLine($card, 'Expiry date', '11 Jul 2031');
        $this->assertOneLine($card, 'Identity type', 'National ID');
        $this->assertOneLine($card, 'NID number', 'NID-987654');
        $this->assertOneLine($card, 'Expiry date', '05 Jan 2032');
        $this->assertDoesNotMatchRegularExpression('/\d{2}:\d{2}\s*(AM|PM)?/i', $card);

        // Kept against Figma (OQ20): badge, download link for every file, footnote.
        $this->assertSame(2, substr_count($card, 'Not reviewed'));
        foreach (array_merge($licenceFiles, $nidFiles) as $name) {
            $this->assertStringContainsString('download="'.$name.'"', $card);
        }
        $this->assertSame(4, substr_count($card, 'download="'));
        $this->assertStringContainsString(self::FOOTNOTE, $card);
    }

    // AC9b (run 20261115, row 14): the card sits in the 1/3 side column, so one document per row with
    // the files stacked under the text; no 7/5 split, labels and values keep their no-wrap / break rules.
    public function test_document_text_and_files_stack_in_the_side_column(): void
    {
        $user = $this->customer();
        $licenceFiles = $this->document($user, 'driving_license', 'DL-123456123578', '2031-07-11');
        $nidFiles = $this->document($user, 'national_id', 'NID-987654', '2032-01-05');

        $this->assertStacked($this->card($user), [['License number', $licenceFiles[0]], ['NID number', $nidFiles[0]]]);
    }

    // uat finding Cuat-F1 (run 20261115): in the 1/3 side column at 1024px a fact row cannot wrap, so the
    // number breaks two characters per line. Each row's container must be able to wrap (flex-wrap).
    public function test_document_fact_rows_can_wrap_in_the_narrow_side_column(): void
    {
        $user = $this->customer();
        $this->document($user, 'driving_license', 'DL-123456123578', '2031-07-11');
        $this->document($user, 'national_id', 'NID-987654', '2032-01-05');
        $this->card($user);

        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$this->page);
        libxml_clear_errors();
        $xp = new DOMXPath($dom);
        $token = fn (string $class) => "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";

        // The card's own fact rows: no other span on this page is a text-nowrap label with these names.
        $names = ['License number', 'Expiry date', 'Identity type', 'NID number', 'Passport number'];
        $labels = $xp->query("//span[{$token('text-nowrap')}][".implode(' or ', array_map(fn ($n) => "normalize-space(.)='{$n}'", $names)).']');
        $found = [];
        foreach ($labels as $label) {
            $value = $xp->query("following-sibling::span[{$token('text-break')}][1]", $label)->item(0);
            $this->assertNotNull($value, "'{$label->textContent}' keeps a text-break value next to its text-nowrap label");
            $found[trim($label->textContent)][] = $label->parentNode->getAttribute('class');
            $this->assertTrue(
                (bool) preg_match('/(?<![\w-])flex-wrap(?![\w-])/', $label->parentNode->getAttribute('class')),
                "the row of '".trim($label->textContent)."' (class: ".$label->parentNode->getAttribute('class').') cannot wrap: it needs the flex-wrap class'
            );
        }

        $this->assertSame(
            ['License number' => 1, 'Expiry date' => 2, 'Identity type' => 1, 'NID number' => 1],
            array_map('count', $found),
            'every fact row of both documents is checked'
        );
    }

    public function test_label_and_value_rows_do_not_use_the_narrow_dl_columns(): void
    {
        $user = $this->customer();
        $this->document($user, 'driving_license', 'DL-1', '2031-07-11');

        $card = $this->card($user);

        $this->assertDoesNotMatchRegularExpression('/<dt class="col-6/', $card);
        $this->assertDoesNotMatchRegularExpression('/<dd class="col-6/', $card);
    }

    // Status badges: approved, pending, expired.
    public function test_approved_document_shows_the_approved_badge(): void
    {
        $user = $this->customer();
        $this->document($user, 'driving_license', 'DL-OK', '2031-07-11', 'approved');

        $card = $this->card($user);

        $this->assertStringContainsString('Approved', $card);
        $this->assertStringNotContainsString('Not reviewed', $card);
        $this->assertStringNotContainsString('Expired', $card);
        $this->assertOneLine($card, 'License number', 'DL-OK');
    }

    public function test_pending_document_shows_not_reviewed(): void
    {
        $user = $this->customer();
        $this->document($user, 'national_id', 'NID-P', '2031-07-11', 'pending');

        $card = $this->card($user);

        $this->assertStringContainsString('Not reviewed', $card);
        $this->assertStringNotContainsString('Approved', $card);
        $this->assertStringNotContainsString('Expired', $card);
    }

    public function test_expired_document_shows_the_expired_badge_and_its_past_date_without_time(): void
    {
        $user = $this->customer();
        $files = $this->document($user, 'driving_license', 'DL-OLD', '2020-03-05', 'approved');

        $card = $this->card($user);

        $this->assertStringContainsString('Expired', $card);
        $this->assertStringNotContainsString('Approved', $card);
        $this->assertOneLine($card, 'Expiry date', '05 Mar 2020');
        // An expired document still keeps its downloads and the stacked layout.
        $this->assertStringContainsString('download="'.$files[0].'"', $card);
        $this->assertStacked($card, [['License number', $files[0]]]);
    }

    // Missing documents: only the uploaded ones are drawn; none at all, no card.
    public function test_only_the_uploaded_document_is_drawn(): void
    {
        $user = $this->customer();
        $files = $this->document($user, 'driving_license', 'DL-ONLY', '2031-07-11');

        $card = $this->card($user);

        $this->assertStacked($card, [['License number', $files[0]]]);
        $this->assertOneLine($card, 'License number', 'DL-ONLY');
        $this->assertStringNotContainsString('NID number', $card);
        $this->assertStringNotContainsString('Identity type', $card);
        $this->assertStringNotContainsString('Passport number', $card);
    }

    public function test_a_customer_without_documents_has_no_card(): void
    {
        $user = $this->customer();

        $this->actingAsRentalAdmin()
            ->get(route('admin.users.customer.rental.view', ['user_id' => $user->id, 'module' => true]))
            ->assertOk()->assertDontSee(self::HEADING);
    }

    // Passport keeps its label (OQ16: Passport unchanged).
    public function test_passport_card_keeps_the_passport_number_label(): void
    {
        $user = $this->customer();
        $files = $this->document($user, 'passport', 'P-5551212', '2033-09-30');

        $card = $this->card($user);

        $this->assertOneLine($card, 'Identity type', 'Passport');
        $this->assertOneLine($card, 'Passport number', 'P-5551212');
        $this->assertOneLine($card, 'Expiry date', '30 Sep 2033');
        $this->assertStringNotContainsString('NID number', $card);
        $this->assertStringNotContainsString('License number', $card);
        $this->assertStacked($card, [['Passport number', $files[0]]]);
    }

    // AC34c / OQ16 on the card: the old names are gone, the type names stay.
    public function test_card_uses_the_figma_number_labels_and_drops_the_old_names(): void
    {
        $user = $this->customer();
        $this->document($user, 'driving_license', 'DL-1', '2031-07-11');
        $this->document($user, 'national_id', 'NID-1', '2031-07-11');

        $page = $this->actingAsRentalAdmin()
            ->get(route('admin.users.customer.rental.view', ['user_id' => $user->id, 'module' => true]))
            ->assertOk();

        $page->assertSee('License number')->assertSee('NID number')->assertSee('National ID')->assertSee('Driving license')
            ->assertDontSee('Driving license number')->assertDontSee('National ID number')->assertDontSee('NID card');
    }

    // AC34c: the same two labels in the drawer of the admin trip page.
    public function test_drawer_uses_the_same_number_labels(): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven_documents'],
            ['value' => json_encode(['driving_license' => 1, 'identity' => ['status' => 1, 'types' => ['national_id', 'passport']]])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $user = $this->customer();
        $this->document($user, 'driving_license', 'DL-DRAWER', '2031-07-11');
        $this->document($user, 'national_id', 'NID-DRAWER', '2031-07-11');
        $tripId = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $user->id, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'day_wise', 'driven_by' => 'self', 'quantity' => 1,
            'user_info' => json_encode(['contact_person_name' => 'A', 'contact_person_number' => '1', 'contact_person_email' => 'a@b.c']),
            'pickup_location' => json_encode(['location_name' => 'A', 'lat' => '23.8', 'lng' => '90.4']),
            'destination_location' => json_encode(['location_name' => 'B', 'lat' => '23.9', 'lng' => '90.5']),
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $tripId))
            ->assertOk()->assertSee('View required documents')->getContent();
        $start = strpos($html, 'id="customerDocumentsDrawer"');
        $this->assertNotFalse($start, 'The documents drawer is missing.');
        $drawer = substr($html, $start, 6000);

        $this->assertStringContainsString('License number', $drawer);
        $this->assertStringContainsString('NID number', $drawer);
        $this->assertStringContainsString('DL-DRAWER', $drawer);
        $this->assertStringNotContainsString('Driving license number', $drawer);
        $this->assertStringNotContainsString('National ID number', $drawer);
        $this->assertStringNotContainsString('NID card', $drawer);
        // Type names are unchanged where they are titles / the identity type.
        $this->assertStringContainsString('Driving license', $drawer);
        $this->assertStringContainsString('National ID', $drawer);
    }
}
