<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vendor;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Vendor trip details page (chunk 5). AC35 comes first and is written against the page as it was
 * before the redesign: every working control must still be there, found by its stable marker (form
 * action, data-url, data-target, id, name), never by a layout class the redesign replaces.
 */
class RentalVendorTripDetailsDesignTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $customer;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven_documents'],
            ['value' => json_encode(['driving_license' => 1, 'identity' => ['status' => 1, 'types' => ['national_id', 'passport']]])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $this->customer = User::forceCreate([
            'f_name' => 'Design', 'l_name' => 'Customer', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'design-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'status' => 1,
        ]);

        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }

    /**
     * One trip of the provider fixture with one detail line, a pickup and a destination, and user_info.
     *
     * @param  string  $flow  driver | self
     * @param  string  $status  pending | confirmed | ongoing | completed_unpaid | completed_paid | canceled
     * @param  array{unit?: bool, driver?: bool, deposit?: string, documents?: bool, terms?: bool}  $with
     *                                                                                                     unit: a unit assigned; driver: that unit has a driver; deposit: unpaid|paid row;
     *                                                                                                     documents: the customer's licence and ID on file; terms: charges_snapshot
     */
    private function tripFor(string $flow, string $status, array $with = []): Trips
    {
        $completed = str_starts_with($status, 'completed');
        $tripStatus = $completed ? 'completed' : $status;
        $start = now()->addDay()->setTime(10, 0);
        $type = 'hourly';

        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->customer->id, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => $tripStatus, 'payment_status' => $status === 'completed_paid' ? 'paid' : 'unpaid',
            'payment_method' => 'cash_payment', 'trip_type' => $type, 'driven_by' => $flow, 'quantity' => 1,
            'estimated_hours' => 2, 'schedule_at' => $start, 'estimated_trip_end_time' => $start->copy()->addHours(2),
            'created_at' => now(), 'updated_at' => now(),
            'user_info' => json_encode(['contact_person_name' => 'Design', 'contact_person_number' => '1', 'contact_person_email' => 'd@x.y']),
            'pickup_location' => json_encode(['location_name' => 'Garage', 'lat' => (string) $this->lat, 'lng' => (string) $this->lng]),
            'destination_location' => $flow === 'driver' ? json_encode(['location_name' => 'Airport', 'lat' => '23.7', 'lng' => '90.4']) : null,
            'cancellation_reason' => $status === 'canceled' ? 'Vehicle broke down' : null,
            'cancellation_note' => $status === 'canceled' ? 'Sorry about that' : null,
            'canceled_by' => $status === 'canceled' ? 'vendor' : 'none',
            'charges_snapshot' => ($with['terms'] ?? false)
                ? json_encode(['lines' => [['customer_bears_fuel_cost' => 1, 'customer_bears_toll_cost' => 0]]]) : null,
        ]);
        $detailId = DB::table('trip_details')->insertGetId([
            'trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1,
            'price' => 100, 'calculated_price' => 100, 'original_price' => 100,
            'rental_type' => $type, 'driven_by' => $flow, 'tax_status' => 'excluded', 'tax_percentage' => 0,
            'vehicle_details' => json_encode(['name' => 'Test sedan', 'hourly_price' => 100]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($with['unit'] ?? false) {
            $driverId = null;
            if ($with['driver'] ?? false) {
                $driverId = DB::table('vehicle_drivers')->insertGetId([
                    'provider_id' => $this->storeId, 'first_name' => 'Zed', 'last_name' => 'Driver',
                    'phone' => '01711111111', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('trip_vehicle_details')->insert([
                'trip_id' => $id, 'trip_details_id' => $detailId, 'vehicle_id' => $this->vehicleId,
                'vehicle_identity_id' => DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->orderBy('id')->value('id'),
                'vehicle_driver_id' => $driverId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        if (isset($with['deposit'])) {
            DB::table('trip_deposits')->insert([
                'trip_id' => $id, 'user_id' => $this->customer->id, 'provider_id' => $this->storeId, 'amount' => 100,
                'status' => $with['deposit'], 'payment_method' => 'bkash', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        if ($with['documents'] ?? false) {
            foreach (['driving_license', 'national_id'] as $docType) {
                DB::table('rental_customer_documents')->insert([
                    'user_id' => $this->customer->id, 'type' => $docType, 'number' => 'N-'.$docType,
                    'expiry_date' => now()->addYear()->toDateString(),
                    'images' => json_encode([['name' => $docType.'.png', 'type' => 'image']]),
                    'storage' => 'public', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        return Trips::findOrFail($id);
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function occurrences(DOMXPath $page, string $query): int
    {
        return $page->query($query)->length;
    }

    private function assertMarker(DOMXPath $page, bool $expected, string $query, string $what): void
    {
        $this->assertSame($expected ? 1 : 0, min(1, $this->occurrences($page, $query)),
            $what.($expected ? ' is missing' : ' must not be there'));
    }

    public static function flowsByStatus(): array
    {
        $cases = [];
        foreach (['driver', 'self'] as $flow) {
            foreach (['pending', 'confirmed', 'ongoing', 'completed_unpaid', 'completed_paid', 'canceled'] as $status) {
                $units = $flow === 'driver' ? ['none', 'unit', 'unit_driver'] : ['none', 'unit'];
                foreach ($units as $unit) {
                    $cases["$flow $status units:$unit"] = [$flow, $status, $unit];
                }
            }
        }

        return $cases;
    }

    /**
     * AC35: for each flow, status and assignment state, every control sits where today's page puts it.
     *
     * Today's conditions, read from provider/trip/details.blade.php:
     * - status menu: nextStatuses() minus completed/canceled as data-url links on the status route;
     *   completed -> #tripCompleteModal, canceled -> #tripDenyModal (their modals are included only
     *   while the trip is not completed or canceled)
     * - Trip setup card: not canceled and not (completed and paid); payment links only on a completed,
     *   unpaid trip
     * - Edit trip only while pending; Print invoice always
     * - assign vehicle (add or edit pencil) only while confirmed; Assign driver only for driver-driven
     *   trips with a unit and no driver; the driver edit button only while confirmed or ongoing
     * - provider map opener on driver-driven trips; documents drawer opener on self-driven trips
     *   whose customer has the documents on file; the deposit card only when a deposit exists, read-only
     */
    #[DataProvider('flowsByStatus')]
    public function test_every_control_survives_the_redesign(string $flow, string $status, string $unit): void
    {
        $self = $flow === 'self';
        $with = ['unit' => $unit !== 'none', 'driver' => $unit === 'unit_driver', 'terms' => true];
        if ($self) {
            // Confirming a self-driven trip needs the documents, and moving it on needs the paid deposit.
            $with += ['deposit' => 'paid', 'documents' => true];
        }
        $trip = $this->tripFor($flow, $status, $with);
        $tripStatus = $trip->trip_status;

        $expectedNext = match ($tripStatus) {
            'pending' => ['confirmed', 'canceled'],
            'confirmed' => ['ongoing', 'canceled'],
            'ongoing' => $self ? ['completed'] : ['completed', 'canceled'],
            default => [],
        };
        $this->assertSame($expectedNext, app(TripService::class)->nextStatuses($trip), 'the fixture is not in the state this case means');

        $html = $this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()->getContent();
        $page = $this->xpath($html);

        // Status menu.
        $open = ! in_array($tripStatus, ['completed', 'canceled'], true);
        foreach (['pending', 'confirmed', 'ongoing'] as $next) {
            $url = route('vendor.trip.status', ['id' => $trip->id, 'status' => $next]);
            $this->assertMarker($page, in_array($next, $expectedNext, true), "//*[@data-url='{$url}' and contains(concat(' ', normalize-space(@class), ' '), ' route-alert ')]", "status link to {$next}");
        }
        foreach (['completed', 'canceled'] as $next) {
            $url = route('vendor.trip.status', ['id' => $trip->id, 'status' => $next]);
            $this->assertMarker($page, false, "//*[@data-url='{$url}']", "status link to {$next} (it opens a popup instead)");
        }
        $this->assertMarker($page, in_array('completed', $expectedNext, true), "//*[@data-toggle='modal' and @data-target='#tripCompleteModal']", 'complete opener');
        $this->assertMarker($page, in_array('canceled', $expectedNext, true), "//*[@data-toggle='modal' and @data-target='#tripDenyModal']", 'deny/cancel opener');
        if (in_array('canceled', $expectedNext, true)) {
            // VEN-R15: the opener says Cancel in every state, never Deny.
            $this->assertSame(translate('messages.Cancel'), trim($page->query("//*[@data-toggle='modal' and @data-target='#tripDenyModal']")->item(0)->textContent));
        }
        $this->assertMarker($page, $open, '//*[@id="trip-status-toggle"]', 'trip status toggle');

        // The popups post to the status route; the deny one carries the reason and the note.
        $completeUrl = route('vendor.trip.status', ['id' => $trip->id, 'status' => 'completed']);
        $cancelUrl = route('vendor.trip.status', ['id' => $trip->id, 'status' => 'canceled']);
        $this->assertMarker($page, $open, "//div[@id='tripCompleteModal']//form[@action='{$completeUrl}']//input[@name='returned_at']", 'complete popup form');
        $this->assertMarker($page, $open, "//div[@id='tripDenyModal']//form[@action='{$cancelUrl}']", 'deny popup form');
        $this->assertMarker($page, $open, "//div[@id='tripDenyModal']//select[@name='cancellation_reason' and @required]", 'deny reason select');
        $this->assertMarker($page, $open, "//div[@id='tripDenyModal']//textarea[@name='cancellation_note']", 'deny note');

        // Payment status: the links exist only on a completed, unpaid trip.
        $payable = $status === 'completed_unpaid';
        $this->assertMarker($page, $payable, "//*[@data-url='".route('vendor.trip.payment.status', ['id' => $trip->id, 'status' => 'paid'])."']", 'mark-as-paid link');
        $this->assertMarker($page, false, "//*[@data-url='".route('vendor.trip.payment.status', ['id' => $trip->id, 'status' => 'unpaid'])."']", 'mark-as-unpaid link');

        // Edit and print.
        $this->assertMarker($page, $tripStatus === 'pending', "//*[@data-toggle='modal' and @data-target='#editTripModal']", 'Edit trip button');
        $this->assertMarker($page, true, '//div[@id="editTripModal"]//form[@id="updateForm"]//button[@id="edit-trip"]', 'edit trip form');
        $this->assertMarker($page, true, '//div[@id="editTripModal"]//input[@name="quantity"]', 'edit trip quantity input');
        $this->assertMarker($page, true, '//div[@id="editTripModal"]//input[@name="price"]', 'edit trip fare input');
        $this->assertMarker($page, true, "//*[@id='get_calculation_url' and @data-url='".route('vendor.trip.get-calculation')."']", 'edit trip calculation url');
        $this->assertMarker($page, true, "//a[@href='".route('vendor.trip.generate-invoice', ['id' => $trip->id])."']", 'Print invoice');

        // Assign vehicle: the add button or the edit pencil, only while confirmed.
        $assign = "//*[@data-toggle='modal' and @data-target='#assignVehicleModal' and @data-details_id='".DB::table('trip_details')->where('trip_id', $trip->id)->value('id')."']";
        $this->assertSame($tripStatus === 'confirmed' ? 1 : 0, $this->occurrences($page, $assign), 'assign vehicle button count');
        $this->assertSame($tripStatus === 'confirmed' ? 1 : 0, $this->occurrences($page, "//*[contains(concat(' ', normalize-space(@class), ' '), ' assign-vehicle-btn ')]"), 'assign-vehicle-btn count');
        $this->assertMarker($page, true, "//div[@id='assignVehicleModal']//form[@action='".route('vendor.trip.assign.vehicle')."']//button[@type='submit']", 'assign vehicle form');
        $this->assertMarker($page, true, '//div[@id="assignVehicleModal"]//*[@id="vehicleQuantity"]', 'assign vehicle quantity slot');

        // Assign driver.
        $cardShown = $tripStatus !== 'canceled' && ! ($tripStatus === 'completed' && $trip->payment_status === 'paid');
        $needsDriver = ! $self && $unit === 'unit' && $cardShown;
        $this->assertMarker($page, $needsDriver, "//*[@data-toggle='modal' and @data-target='#assignDriverModal']", 'Assign driver button');
        $this->assertMarker($page, true, "//div[@id='assignDriverModal']//form[@action='".route('vendor.trip.assign.driver')."']//input[@name='trip_id' and @value='{$trip->id}']", 'assign driver form');
        $rowId = DB::table('trip_vehicle_details')->where('trip_id', $trip->id)->value('id');
        $this->assertMarker($page, $unit !== 'none', "//div[@id='assignDriverModal']//select[@name='driver_ids[{$rowId}]']", 'driver select for the assigned unit');
        $this->assertMarker($page, $unit === 'unit_driver' && in_array($tripStatus, ['confirmed', 'ongoing'], true),
            "//*[contains(concat(' ', normalize-space(@class), ' '), ' assign-driver-modal ')]", 'driver edit button');
        $this->assertSame($unit === 'unit_driver', str_contains($html, 'Zed Driver'), 'the assigned driver is listed');

        // Map: the route map canvas, the location slots, the provider map popup (driver-driven).
        $this->assertMarker($page, true, '//*[@id="custom_route_line_map_canvas"]', 'route map canvas');
        $this->assertMarker($page, true, '//*[@id="pickup-location-lat"]', 'pickup coordinates slot');
        // Self-driven is not pinned: today its header chip opens the popup; the redesign moves the opener to the driver-only provider card.
        if (! $self) {
            $this->assertMarker($page, true, "//*[@data-toggle='modal' and @data-target='#providerLocationModal']", 'provider map opener');
            $this->assertMarker($page, true, '//div[@id="providerLocationModal"]//*[@id="provider_map_canvas"]', 'provider map popup');
        }

        // Documents drawer (self-driven, documents on file) and the deposit card (self-driven, read-only).
        $this->assertMarker($page, $self, "//a[@data-target='#customerDocumentsDrawer']", 'View required documents opener');
        $this->assertMarker($page, $self, '//div[@id="customerDocumentsDrawer"]', 'documents drawer');
        $this->assertSame($self, str_contains($html, 'Deposit money'), 'the deposit card shows for a trip with a deposit only');
        $this->assertMarker($page, false, '//*[@data-target="#depositApproveModal"]', 'admin-only Approve request button');

        // The page script that drives all of the above.
        $this->assertStringContainsString('Modules/Rental/public/assets/js/admin/view-pages/trip-details.js', $html);
    }

    /** AC35: a canceled trip still shows who canceled it, why, and the note. */
    public function test_canceled_trip_keeps_reason_and_note(): void
    {
        $trip = $this->tripFor('driver', 'canceled');
        $html = $this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()->getContent();

        $this->assertStringContainsString('Vehicle broke down', $html);
        $this->assertStringContainsString('Sorry about that', $html);
    }

    /** AC35: the self-driven deposit gates the status links and the page says why. */
    public function test_unpaid_deposit_removes_the_confirm_link_and_says_why(): void
    {
        $trip = $this->tripFor('self', 'pending', ['deposit' => 'unpaid', 'documents' => true]);
        $this->assertSame(['canceled'], app(TripService::class)->nextStatuses($trip));

        $html = $this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()->getContent();
        $page = $this->xpath($html);

        $this->assertMarker($page, false, "//*[@data-url='".route('vendor.trip.status', ['id' => $trip->id, 'status' => 'confirmed'])."']", 'confirm link');
        $this->assertMarker($page, true, "//*[@data-toggle='modal' and @data-target='#tripDenyModal']", 'deny opener');
        $this->assertStringContainsString('The trip can be confirmed once the customer pays the deposit.', $html);
        $this->assertStringContainsString('Deposit money', $html);
    }

    /** AC35: no documents on file, no confirm link and no drawer; the page says the customer has not uploaded them. */
    public function test_missing_documents_remove_the_confirm_link_and_the_drawer_opener(): void
    {
        $trip = $this->tripFor('self', 'pending', ['deposit' => 'paid']);
        $this->assertSame(['canceled'], app(TripService::class)->nextStatuses($trip));

        $html = $this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()->getContent();
        $page = $this->xpath($html);

        $this->assertMarker($page, false, "//*[@data-url='".route('vendor.trip.status', ['id' => $trip->id, 'status' => 'confirmed'])."']", 'confirm link');
        $this->assertMarker($page, false, "//a[@data-target='#customerDocumentsDrawer']", 'documents opener');
        $this->assertStringContainsString('The customer has not uploaded the required documents.', $html);
    }

    /** AC35: a driver-driven trip never asks for documents. */
    public function test_driver_driven_trip_has_no_documents_drawer(): void
    {
        $trip = $this->tripFor('driver', 'pending', ['documents' => true]);
        $page = $this->xpath($this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()->getContent());

        $this->assertMarker($page, false, "//a[@data-target='#customerDocumentsDrawer']", 'documents opener');
        $this->assertMarker($page, false, '//div[@id="customerDocumentsDrawer"]', 'documents drawer');
    }

    // ---------------------------------------------------------------------------------------------
    // AC36 to AC46: the redesign itself. Written from the spec; they fail until the page is rewritten.
    // ---------------------------------------------------------------------------------------------

    private function vendorHtml(Trips $trip): string
    {
        return $this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()->getContent();
    }

    /** XPath for an element holding a class token. */
    private function cls(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }

    /** Visible text of the page: scripts and styles dropped, entities decoded, whitespace collapsed. */
    private function pageText(string $html): string
    {
        $html = preg_replace('#<(script|style)\b.*?</\1>#si', ' ', $html);

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function textOf(\DOMNode $node): string
    {
        return trim(preg_replace('/\s+/u', ' ', $node->textContent));
    }

    /** The collapsed text of every node an XPath finds. */
    private function textsOf(DOMXPath $page, string $query): array
    {
        $texts = [];
        foreach ($page->query($query) as $node) {
            $texts[] = $this->textOf($node);
        }

        return $texts;
    }

    public static function headerCases(): array
    {
        return ['driver hourly confirmed' => ['driver', 'confirmed'], 'self hourly ongoing' => ['self', 'ongoing']];
    }

    /** @return array<string, mixed> the `$with` every self-driven case needs (see AC35) */
    private function selfWith(): array
    {
        return ['deposit' => 'paid', 'documents' => true];
    }

    /** AC36 */
    #[DataProvider('headerCases')]
    public function test_header_follows_figma(string $flow, string $status): void
    {
        $trip = $this->tripFor($flow, $status, $flow === 'self' ? $this->selfWith() : []);
        $html = $this->vendorHtml($trip);
        $text = $this->pageText($html);

        $this->assertMatchesRegularExpression('/Trip ID\s*#\s*'.$trip->id.'\b/', $text, 'Header title "Trip ID # id"');
        $this->assertStringContainsString('Placed on', $text);
        $this->assertMatchesRegularExpression('/Pickup at\b/', $text);
        $this->assertStringContainsString(\App\CentralLogics\Helpers::time_date_format($trip->schedule_at), $text, 'The Pickup at fact prints schedule_at');

        $flowLabel = RentalTripTypes::flowLabel($flow);
        $this->assertMatchesRegularExpression('/Rent type\s*:\s*'.preg_quote($flowLabel, '/').'/', $text);

        $typeLabel = RentalTripTypes::label($trip->trip_type);
        $span = \Modules\Rental\Support\RentalTripPresenter::length($trip);
        $this->assertMatchesRegularExpression('/Trip type\s*:\s*'.preg_quote($typeLabel, '/').'\s*\(\s*'.preg_quote($span, '/').'\s*\)/', $text);

        $this->assertMatchesRegularExpression('/Rental fare payment status\s*:?\s*unpaid/i', $text);
        $pill = $this->xpath($html)->query("//*[".$this->cls('odv-pill')." and translate(normalize-space(.), 'UNPAID', 'unpaid')='unpaid']");
        $this->assertGreaterThanOrEqual(1, $pill->length, 'The payment status pill');
        $this->assertMatchesRegularExpression('/Rental fare payment method\s*:?\s*'.preg_quote(payment_method_label('cash_payment'), '/').'/i', $text);

        $this->assertStringNotContainsString('class="tdv-steps"', $html);
        $this->assertStringNotContainsString('class="odv-meta"', $html);
    }

    /** AC36: no payment method, no "Rental fare payment method" row. */
    public function test_header_has_no_payment_method_row_without_a_method(): void
    {
        $trip = $this->tripFor('driver', 'confirmed');
        DB::table('trips')->where('id', $trip->id)->update(['payment_method' => null]);

        $this->assertStringNotContainsString('Rental fare payment method', $this->pageText($this->vendorHtml($trip)));
    }

    /** AC36 / OQ12: the Instant / Scheduled marker sits next to "Pickup at" (spec gives no element, so proximity in the text). */
    public function test_instant_or_scheduled_marker_is_next_to_pickup_at(): void
    {
        $instant = $this->pageText($this->vendorHtml($this->tripFor('driver', 'confirmed')));
        $this->assertMatchesRegularExpression('/Pickup at.{0,160}Instant|Instant.{0,160}Pickup at/u', $instant);

        $trip = $this->tripFor('driver', 'confirmed');
        DB::table('trips')->where('id', $trip->id)->update(['scheduled' => 1]);
        $scheduled = $this->pageText($this->vendorHtml($trip));
        $this->assertStringNotContainsString('Instant', $scheduled);
        $this->assertMatchesRegularExpression('/Pickup at.{0,160}Scheduled|Scheduled.{0,160}Pickup at/u', $scheduled);
    }

    /** AC37 */
    public function test_header_keeps_booked_terms(): void
    {
        $trip = $this->tripFor('driver', 'confirmed', ['terms' => true]);
        $html = $this->vendorHtml($trip);
        $page = $this->xpath($html);

        $terms = $this->textsOf($page, '//*['.$this->cls('tdv-head-terms').']');
        $this->assertNotEmpty($terms, 'The terms line (.tdv-head-terms) is missing');
        $this->assertMatchesRegularExpression('/Fuel cost\s*:?\s*Customer pays/', $terms[0]);
        $this->assertMatchesRegularExpression('/Toll cost\s*:?\s*Included/', $terms[0]);

        $text = $this->pageText($html);
        $this->assertStringContainsString('Estimated trip end', $text);
        $this->assertStringContainsString(\App\CentralLogics\Helpers::time_date_format($trip->estimated_trip_end_time), $text);
    }

    /** AC37: no charges_snapshot, no terms; no end time, no "Estimated trip end". */
    public function test_header_terms_and_end_time_are_conditional(): void
    {
        $trip = $this->tripFor('driver', 'confirmed');
        DB::table('trips')->where('id', $trip->id)->update(['estimated_trip_end_time' => null]);
        $html = $this->vendorHtml($trip);
        $page = $this->xpath($html);

        foreach ($this->textsOf($page, '//*['.$this->cls('tdv-head-terms').']') as $text) {
            $this->assertStringNotContainsString('Fuel cost', $text);
            $this->assertStringNotContainsString('Toll cost', $text);
        }
        $this->assertStringNotContainsString('Estimated trip end', $this->pageText($html));
    }

    /** AC38 */
    public function test_self_driven_deposit_strip(): void
    {
        $trip = $this->tripFor('self', 'ongoing', $this->selfWith());
        $html = $this->vendorHtml($trip);
        $strips = $this->textsOf($this->xpath($html), '//*['.$this->cls('tdv-deposit-strip').']');

        $this->assertCount(1, $strips, 'One deposit strip');
        $this->assertStringContainsString('Security deposit money', $strips[0]);
        $this->assertStringContainsString(\App\CentralLogics\Helpers::format_currency(100), $strips[0]);
        $this->assertStringContainsString('Deposit payment method', $strips[0]);
        $this->assertStringContainsStringIgnoringCase('bkash', $strips[0]);

        // The deposit card is still drawn, and now sits below Trip setup.
        $this->assertStringContainsString('Deposit money', $html);
        $this->assertGreaterThan(strpos($html, 'id="trip-status-toggle"'), strpos($html, 'Deposit money'), 'The deposit card comes after Trip setup');
    }

    /** AC38: a driver-driven trip without a deposit has no strip. */
    public function test_driver_driven_trip_has_no_deposit_strip(): void
    {
        $html = $this->vendorHtml($this->tripFor('driver', 'confirmed'));

        $this->assertSame(0, $this->occurrences($this->xpath($html), '//*['.$this->cls('tdv-deposit-strip').']'));
    }

    /** AC38b */
    public function test_self_driven_shows_provider_location_and_deposit(): void
    {
        $trip = $this->tripFor('self', 'pending', $this->selfWith());
        DB::table('trips')->where('id', $trip->id)->update([
            'pickup_location' => json_encode(['location_name' => 'Provider garage', 'lat' => '23.8', 'lng' => '90.4']),
        ]);
        $html = $this->vendorHtml($trip);

        foreach (['Provider location', 'Provider garage', 'Security deposit money', 'Deposit payment method'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString('Customer need to visit provider location for vehicle pickup &amp; return', $html);
    }

    /** AC39 */
    public function test_vehicle_table_columns(): void
    {
        $trip = $this->tripFor('driver', 'confirmed');
        $page = $this->xpath($this->vendorHtml($trip));

        // The edit-trip, assign-driver and assign-vehicle popups have tables of their own; this is the page's vehicle table.
        $headers = $this->textsOf($page, "//table[not(ancestor::div[@id='editTripModal' or @id='assignDriverModal' or @id='assignVehicleModal'])]//th");
        $this->assertSame(['Vehicle details', 'Unit fare', 'Quantity', 'Duration', 'Fare'], $headers);
    }

    public static function setupStatuses(): array
    {
        return [
            'driver pending' => ['driver', 'pending'], 'driver confirmed' => ['driver', 'confirmed'], 'driver ongoing' => ['driver', 'ongoing'],
            'self pending' => ['self', 'pending'], 'self confirmed' => ['self', 'confirmed'], 'self ongoing' => ['self', 'ongoing'],
        ];
    }

    /** AC40 */
    #[DataProvider('setupStatuses')]
    public function test_payment_status_is_read_only_before_completion(string $flow, string $status): void
    {
        $trip = $this->tripFor($flow, $status, $flow === 'self' ? $this->selfWith() : []);
        $html = $this->vendorHtml($trip);
        $page = $this->xpath($html);

        $toggle = $page->query('//button[@id="payment-status-toggle"]');
        $this->assertSame(1, $toggle->length, 'Payment status toggle is missing');
        $this->assertTrue($toggle->item(0)->hasAttribute('disabled'), 'The toggle must be disabled before completion');
        $this->assertStringContainsStringIgnoringCase('unpaid', $this->textOf($toggle->item(0)));
        $this->assertSame(0, $this->occurrences($page, '//*[@aria-labelledby="payment-status-toggle"]'), 'No menu under the disabled toggle');

        foreach (['paid', 'unpaid'] as $next) {
            $this->assertSame(0, $this->occurrences($page, "//*[@data-url='".route('vendor.trip.payment.status', ['id' => $trip->id, 'status' => $next])."']"));
        }
        $notes = $this->textsOf($page, '//*['.$this->cls('odv-note').' and '.$this->cls('odv-note--info').' and '.$this->cls('mt-3').' and '.$this->cls('mb-3').']');
        $this->assertContains('The customer pays the fare after the trip ends.', $notes);
    }

    /** AC40: completed and unpaid keeps the enabled dropdown with the link. */
    public function test_payment_status_is_enabled_on_a_completed_unpaid_trip(): void
    {
        $trip = $this->tripFor('driver', 'completed_unpaid');
        $page = $this->xpath($this->vendorHtml($trip));

        $toggle = $page->query('//button[@id="payment-status-toggle"]');
        $this->assertSame(1, $toggle->length);
        $this->assertFalse($toggle->item(0)->hasAttribute('disabled'));
        $this->assertSame(1, $this->occurrences($page, "//*[@data-url='".route('vendor.trip.payment.status', ['id' => $trip->id, 'status' => 'paid'])."']"));
    }

    /** AC41 */
    public function test_map_card_has_expand_modal(): void
    {
        $trip = $this->tripFor('driver', 'confirmed');
        $page = $this->xpath($this->vendorHtml($trip));

        $this->assertSame(1, $this->occurrences($page, "//button[@data-toggle='modal' and @data-target='#tripMapModal']"), 'Expand button');
        $this->assertSame(1, $this->occurrences($page, "//div[@id='tripMapModal']//*[@id='trip_map_modal_canvas']"), 'Full-screen map canvas');
        $this->assertGreaterThanOrEqual(1, $this->occurrences($page, '//*['.$this->cls('tdv-route__stop--pickup').']'));
        $this->assertGreaterThanOrEqual(1, $this->occurrences($page, '//*['.$this->cls('tdv-route__stop--drop').']'), 'Destination caption when the trip has one');
    }

    /** AC41: no named destination, no destination caption. */
    public function test_map_card_has_no_destination_caption_without_a_destination(): void
    {
        $trip = $this->tripFor('driver', 'confirmed');
        DB::table('trips')->where('id', $trip->id)->update(['destination_location' => null]);
        $page = $this->xpath($this->vendorHtml($trip));

        $this->assertSame(0, $this->occurrences($page, '//*['.$this->cls('tdv-route__stop--drop').']'));
        $this->assertGreaterThanOrEqual(1, $this->occurrences($page, '//*['.$this->cls('tdv-route__stop--pickup').']'));
    }

    /** AC41: self-driven keeps the Provider location card and has no map-modal trigger. */
    public function test_self_driven_has_no_map_expand_trigger(): void
    {
        $html = $this->vendorHtml($this->tripFor('self', 'ongoing', $this->selfWith()));

        $this->assertSame(0, $this->occurrences($this->xpath($html), "//*[@data-target='#tripMapModal']"));
        $this->assertStringContainsString('Provider location', $html);
    }

    /** AC41: the shared script draws any canvas, and starts the modal map when it opens. */
    public function test_trip_details_js_takes_a_canvas_id(): void
    {
        $js = file_get_contents(base_path('Modules/Rental/public/assets/js/admin/view-pages/trip-details.js'));

        $this->assertMatchesRegularExpression('/function initializeCustomRouteLocationMap\(\s*canvasId\s*=\s*[\'"]custom_route_line_map_canvas[\'"]\s*\)/', $js);
        $this->assertMatchesRegularExpression('/#tripMapModal[\'"]\)\.on\([\'"]shown\.bs\.modal/', $js);
        $this->assertMatchesRegularExpression('/createMap\(\s*canvasId\s*,/', $js);
    }

    /** AC42 */
    public function test_provider_card_on_driver_driven_only(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['address' => 'Road 5, Test Town']);
        // This provider is new, so its completed trips are exactly the ones written here.
        $this->tripFor('driver', 'completed_paid');
        $this->tripFor('driver', 'completed_unpaid');
        $trip = $this->tripFor('driver', 'confirmed');
        $served = DB::table('trips')->where(['provider_id' => $this->storeId, 'trip_status' => 'completed'])->count();
        $this->assertSame(2, $served);

        $html = $this->vendorHtml($trip);
        $page = $this->xpath($html);

        $cards = $this->textsOf($page, '//*['.$this->cls('tdv-provider-card').']');
        $this->assertCount(1, $cards, 'One provider card');
        $this->assertStringContainsString('Rental test provider', $cards[0]);
        $this->assertStringContainsString('01700000000', $cards[0]);
        $this->assertStringContainsString('Road 5, Test Town', $cards[0]);
        $this->assertMatchesRegularExpression('/(\b'.$served.'\s*Trip served)|(Trip served\s*:?\s*'.$served.'\b)/', $cards[0]);

        $this->assertSame(1, $this->occurrences($page, "//*[".$this->cls('tdv-provider-card')."]//*[@data-toggle='modal' and @data-target='#providerLocationModal']"), 'Address button');
        $this->assertSame(0, $this->occurrences($page, "//*[".$this->cls('odv-head__facts')."]//*[@data-target='#providerLocationModal']"), 'The header chip is gone');

        $self = $this->xpath($this->vendorHtml($this->tripFor('self', 'ongoing', $this->selfWith())));
        $this->assertSame(0, $this->occurrences($self, '//*['.$this->cls('tdv-provider-card').']'));
    }

    /** AC43 */
    public function test_cancel_reason_and_note_in_one_box(): void
    {
        $trip = $this->tripFor('driver', 'canceled');
        $html = $this->vendorHtml($trip);
        $boxes = $this->textsOf($this->xpath($html), '//*['.$this->cls('odv-note--danger').']');

        $together = array_filter($boxes, fn ($text) => str_contains($text, 'Cancel reason') && str_contains($text, 'Cancel note'));
        $this->assertCount(1, $together, 'One danger box holds the reason and the note');
        $box = array_values($together)[0];
        $this->assertStringContainsString('Vehicle broke down', $box);
        $this->assertStringContainsString('Sorry about that', $box);
        $this->assertCount(0, array_filter($boxes, fn ($text) => str_contains($text, 'Cancel note') && ! str_contains($text, 'Cancel reason')), 'No separate note box');

        // OQ20(i): who canceled it is still shown.
        $this->assertMatchesRegularExpression('/Canceled by\s*:?\s*vendor/i', $this->pageText($html));
    }

    public static function popupStatuses(): array
    {
        return ['pending' => ['pending'], 'confirmed' => ['confirmed']];
    }

    /** AC44 */
    #[DataProvider('popupStatuses')]
    public function test_cancel_popup_follows_figma(string $status): void
    {
        DB::table('trip_cancel_reasons')->insert(['reason' => 'Provider reason A', 'user_type' => 'provider', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('trip_cancel_reasons')->insert(['reason' => 'Provider reason off', 'user_type' => 'provider', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $trip = $this->tripFor('driver', $status);
        $html = $this->vendorHtml($trip);
        $page = $this->xpath($html);

        $this->assertPopupCopy($page, $status);

        // The menu item that opens the popup.
        $item = $this->textsOf($page, "//*[@data-toggle='modal' and @data-target='#tripDenyModal']");
        // QA VEN-R15: the item says Cancel in every state (it said Deny on a pending trip).
        $this->assertSame(['Cancel'], $item);

        $this->assertMatchesRegularExpression('/<select[^>]*name="cancellation_reason"[^>]*required/', $html);
        $options = $this->textsOf($page, "//div[@id='tripDenyModal']//select[@name='cancellation_reason']/option");
        $this->assertContains('Provider reason A', $options);
        $this->assertNotContains('Provider reason off', $options);
    }

    /** The copy the Figma popup uses (OQ13), asserted on a page that holds #tripDenyModal. */
    private function assertPopupCopy(DOMXPath $page, string $status): void
    {
        $modal = $page->query("//div[@id='tripDenyModal']");
        $this->assertSame(1, $modal->length, 'The popup is missing');
        $text = $this->textOf($modal->item(0));

        if ($status === 'pending') {
            $this->assertStringContainsString('Cancel This Trip Request?', $text);
            $this->assertStringContainsString("Please provide a reason for Cancelling the customer's Trip Request.", $text);
        } else {
            $this->assertStringContainsString('Cancel this trip?', $text);
            $this->assertStringContainsString('Please provide a reason for cancelling this trip.', $text);
        }

        $buttons = $this->textsOf($page, "//div[@id='tripDenyModal']//button[not(contains(@class,'close'))]");
        $this->assertContains('No, Keep', $buttons);
        $this->assertContains('Yes Cancel', $buttons);

        $select = $page->query("//div[@id='tripDenyModal']//select[@name='cancellation_reason']");
        $this->assertSame(1, $select->length);
        $selectId = $select->item(0)->getAttribute('id');
        $this->assertNotSame('', $selectId, 'The reason select needs an id for its label');
        $labels = $this->textsOf($page, "//div[@id='tripDenyModal']//label[@for='{$selectId}']");
        $this->assertNotEmpty($labels, 'The reason select needs a label');
        $this->assertStringContainsString('Cancel reason', $labels[0]);

        $note = $page->query("//div[@id='tripDenyModal']//textarea[@name='cancellation_note']");
        $this->assertSame(1, $note->length);
        $this->assertSame('Add a note for the customer (optional)', $note->item(0)->getAttribute('placeholder'));
    }

    /** AC45: the shared parts still render on the admin page, with the same popup copy and the admin's own reasons. */
    public function test_admin_page_still_renders_shared_parts(): void
    {
        DB::table('trip_cancel_reasons')->insert(['reason' => 'Admin reason A', 'user_type' => 'admin', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('trip_cancel_reasons')->insert(['reason' => 'Provider only reason', 'user_type' => 'provider', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $trip = $this->tripFor('driver', 'pending');

        $html = $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip->id))->assertOk()->getContent();
        $page = $this->xpath($html);

        $this->assertStringContainsString('id="tripDenyModal"', $html);
        $cancelUrl = route('admin.rental.trip.status', ['id' => $trip->id, 'status' => 'canceled']);
        $this->assertSame(1, $this->occurrences($page, "//div[@id='tripDenyModal']//form[@action='{$cancelUrl}']"));
        $this->assertMatchesRegularExpression('/<select[^>]*name="cancellation_reason"[^>]*required/', $html);
        $options = $this->textsOf($page, "//div[@id='tripDenyModal']//select[@name='cancellation_reason']/option");
        $this->assertContains('Admin reason A', $options);
        $this->assertNotContains('Provider only reason', $options);
        $this->assertPopupCopy($page, 'pending');
        $this->assertSame(1, $this->occurrences($page, '//*[@id="custom_route_line_map_canvas"]'));
    }

    /** AC46 */
    public function test_documents_drawer_follows_figma(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('rental-customer-document/licence.png', 'x');
        Storage::disk('public')->put('rental-customer-document/passport.png', 'x');

        $trip = $this->tripFor('self', 'pending', ['deposit' => 'paid']);
        $licence = DB::table('rental_customer_documents')->insertGetId([
            'user_id' => $this->customer->id, 'type' => 'driving_license', 'number' => 'LIC-777', 'expiry_date' => now()->addYear()->toDateString(),
            'images' => json_encode([['name' => 'licence.png', 'type' => 'image']]), 'storage' => 'public', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $passport = DB::table('rental_customer_documents')->insertGetId([
            'user_id' => $this->customer->id, 'type' => 'passport', 'number' => 'PAS-888', 'expiry_date' => now()->subYear()->toDateString(),
            'images' => json_encode([['name' => 'passport.png', 'type' => 'image']]), 'storage' => 'public', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trips')->where('id', $trip->id)->update(['customer_document_ids' => json_encode([$licence, $passport])]);

        $page = $this->xpath($this->vendorHtml($trip));
        $drawer = "//div[@id='customerDocumentsDrawer']";

        // Label : value pairs, the label in a no-wrap element.
        $labels = $this->textsOf($page, $drawer.'//*['.$this->cls('text-nowrap').']');
        foreach ([\Modules\Rental\Support\RentalCustomerDocuments::numberLabel('driving_license'),
            \Modules\Rental\Support\RentalCustomerDocuments::numberLabel('passport'), 'Expiry date'] as $label) {
            $this->assertContains($label, $labels, "Label {$label} must sit in a text-nowrap element");
        }
        $drawerText = $this->textsOf($page, $drawer)[0];
        $this->assertStringContainsString('LIC-777', $drawerText);
        $this->assertStringContainsString('PAS-888', $drawerText);

        // Files inside a white rounded box, with their download links.
        $this->assertSame(2, $this->occurrences($page, $drawer.'//div['.$this->cls('bg-white').' and '.$this->cls('rounded').']//img'), 'Both files are inside a bg-white rounded box');
        $this->assertSame(2, $this->occurrences($page, $drawer.'//a[@download]'), 'Download links');

        // Unchanged: badges and the confirm note on a pending trip.
        $this->assertStringContainsString('Approved', $drawerText);
        $this->assertStringContainsString('Expired', $drawerText);
        $this->assertStringContainsString('Confirming the trip approves these documents. Use Deny if they are not acceptable.', $drawerText);
    }


    // ---------------------------------------------------------------------------------------------
    // Fix loop 2 regressions
    // ---------------------------------------------------------------------------------------------

    /** The four status-change labels the header shows, and the trip column each one reads. */
    private const STEP_FACTS = ['Confirmed at' => 'confirmed', 'Started at' => 'ongoing', 'Completed at' => 'completed', 'Canceled at' => 'canceled'];

    /**
     * Writes the status-change times (a different day each, so the formatted texts differ) and
     * returns the formatted text per column.
     *
     * @param  list<string>  $columns
     * @return array<string, string>
     */
    private function stampSteps(Trips $trip, array $columns): array
    {
        $days = ['confirmed' => 4, 'ongoing' => 3, 'completed' => 2, 'canceled' => 1];
        $update = [];
        foreach ($columns as $column) {
            $update[$column] = now()->subDays($days[$column])->setTime(9, 30, 0);
        }
        DB::table('trips')->where('id', $trip->id)->update($update);
        $fresh = $trip->fresh();

        return collect($columns)->mapWithKeys(fn ($column) => [$column => \App\CentralLogics\Helpers::time_date_format($fresh->getAttribute($column))])->all();
    }

    /** @param  list<string>  $shown  labels (keys of STEP_FACTS) that must be there, with their times */
    private function assertStepFacts(string $html, array $shown, array $times): void
    {
        $text = $this->pageText($html);
        foreach (self::STEP_FACTS as $label => $column) {
            if (in_array($label, $shown, true)) {
                $this->assertMatchesRegularExpression('/'.preg_quote($label, '/').'\s*:?\s*'.preg_quote($times[$column], '/').'/', $text, "{$label} fact with its time");
            } else {
                $this->assertStringNotContainsString($label, $text, "{$label} must not show");
            }
        }
        $this->assertStringNotContainsString('class="tdv-steps"', $html);
        $this->assertSame(0, $this->occurrences($this->xpath($html), '//*['.$this->cls('tdv-steps').']'), 'No stepper');
    }

    /** C5-F2: a pending trip has reached no step. */
    public function test_c5_f2_pending_trip_shows_no_status_times(): void
    {
        $trip = $this->tripFor('driver', 'pending');

        $this->assertStepFacts($this->vendorHtml($trip), [], []);
    }

    /** C5-F2 */
    public function test_c5_f2_confirmed_trip_shows_confirmed_time_only(): void
    {
        $trip = $this->tripFor('driver', 'confirmed');
        $times = $this->stampSteps($trip, ['confirmed']);

        $this->assertStepFacts($this->vendorHtml($trip), ['Confirmed at'], $times);
    }

    /** C5-F2 */
    public function test_c5_f2_ongoing_trip_shows_confirmed_and_started_times(): void
    {
        $trip = $this->tripFor('driver', 'ongoing');
        $times = $this->stampSteps($trip, ['confirmed', 'ongoing']);

        $this->assertStepFacts($this->vendorHtml($trip), ['Confirmed at', 'Started at'], $times);
    }

    /** C5-F2: a completed trip shows all three. */
    public function test_c5_f2_completed_trip_shows_all_three_times(): void
    {
        $trip = $this->tripFor('driver', 'completed_paid');
        $times = $this->stampSteps($trip, ['confirmed', 'ongoing', 'completed']);

        $this->assertStepFacts($this->vendorHtml($trip), ['Confirmed at', 'Started at', 'Completed at'], $times);
    }

    /** C5-F2: a step with no timestamp on the trip shows nothing, even when the trip is past it. */
    public function test_c5_f2_a_step_without_a_timestamp_is_not_shown(): void
    {
        $trip = $this->tripFor('driver', 'completed_paid');
        $times = $this->stampSteps($trip, ['confirmed', 'completed']);

        $this->assertStepFacts($this->vendorHtml($trip), ['Confirmed at', 'Completed at'], $times);
    }

    /** C5-F2: canceled from confirmed shows Canceled at, and no Started / Completed. */
    public function test_c5_f2_trip_canceled_from_confirmed_shows_canceled_time_and_no_later_steps(): void
    {
        $trip = $this->tripFor('driver', 'canceled');
        $times = $this->stampSteps($trip, ['confirmed', 'canceled']);

        // Confirmed was reached and has its time, so its fact stays too (the old stepper showed it).
        $this->assertStepFacts($this->vendorHtml($trip), ['Confirmed at', 'Canceled at'], $times);
    }

    /** C5-F2: same on a self-driven trip. */
    public function test_c5_f2_self_driven_ongoing_trip_shows_its_times(): void
    {
        $trip = $this->tripFor('self', 'ongoing', $this->selfWith());
        $times = $this->stampSteps($trip, ['confirmed', 'ongoing']);

        $this->assertStepFacts($this->vendorHtml($trip), ['Confirmed at', 'Started at'], $times);
    }

    /** C5-F3: without a pickup time there is no "Pickup at" line, and "Instant" still shows. */
    public function test_c5_f3_instant_marker_shows_without_a_pickup_time(): void
    {
        $trip = $this->tripFor('driver', 'confirmed');
        DB::table('trips')->where('id', $trip->id)->update(['schedule_at' => null]);
        $text = $this->pageText($this->vendorHtml($trip));

        $this->assertStringNotContainsString('Pickup at', $text);
        $this->assertStringContainsString('Instant', $text);
    }

    /** C5-F3: a scheduled trip with no pickup time still shows "Scheduled". */
    public function test_c5_f3_scheduled_marker_shows_without_a_pickup_time(): void
    {
        $trip = $this->tripFor('driver', 'confirmed');
        // The end time is cleared too: the complete popup prints "Scheduled end" from it.
        DB::table('trips')->where('id', $trip->id)->update(['schedule_at' => null, 'estimated_trip_end_time' => null, 'scheduled' => 1]);
        $text = $this->pageText($this->vendorHtml($trip));

        $this->assertStringNotContainsString('Pickup at', $text);
        $this->assertStringNotContainsString('Instant', $text);
        $this->assertMatchesRegularExpression('/\bScheduled\b/', $text);
    }

    /** C5-F3: with a pickup time the marker stays next to "Pickup at" (both kinds). */
    public function test_c5_f3_marker_stays_next_to_pickup_at_when_the_time_is_set(): void
    {
        foreach ([[0, 'Instant'], [1, 'Scheduled']] as [$scheduled, $marker]) {
            $trip = $this->tripFor('driver', 'confirmed');
            DB::table('trips')->where('id', $trip->id)->update(['scheduled' => $scheduled]);
            $text = $this->pageText($this->vendorHtml($trip));

            $this->assertStringContainsString(\App\CentralLogics\Helpers::time_date_format($trip->schedule_at), $text);
            $this->assertMatchesRegularExpression("/Pickup at.{0,160}{$marker}|{$marker}.{0,160}Pickup at/u", $text, "{$marker} next to Pickup at");
        }
    }


    /** C5-F5: the payment_failed time is a header fact, "Payment failed : time", formatted like the other status times. */
    public function test_c5_f5_payment_failed_time_shows_as_a_header_fact(): void
    {
        $trip = $this->tripFor('driver', 'payment_failed');
        DB::table('trips')->where('id', $trip->id)->update(['payment_failed' => now()->subDays(2)->setTime(9, 30, 0)]);
        $expected = \App\CentralLogics\Helpers::time_date_format($trip->fresh()->payment_failed);

        $html = $this->vendorHtml($trip);

        $this->assertMatchesRegularExpression('/Payment failed\s*:?\s*'.preg_quote($expected, '/').'/', $this->pageText($html));
        $this->assertSame(0, $this->occurrences($this->xpath($html), '//*['.$this->cls('tdv-steps').']'), 'No stepper');
    }

    /** C5-F5: an empty payment_failed timestamp shows no "Payment failed" fact. */
    public function test_c5_f5_no_payment_failed_fact_without_a_timestamp(): void
    {
        $trip = $this->tripFor('driver', 'confirmed');
        $this->assertNull($trip->payment_failed);

        // Only the header facts: the vendor sidebar always prints a "Payment failed" count.
        $facts = $this->textsOf($this->xpath($this->vendorHtml($trip)), '//*['.$this->cls('tdv-facts').']');
        $this->assertNotEmpty($facts, 'The header facts block (.tdv-facts) is missing');
        foreach ($facts as $text) {
            $this->assertStringNotContainsString('Payment failed', $text);
        }
    }
}
