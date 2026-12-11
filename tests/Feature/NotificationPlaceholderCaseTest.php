<?php

namespace Tests\Feature;

use App\Mail\AdversitementStatusMail;
use App\Models\EmailTemplate;
use App\Support\Notification\NotificationText;
use Tests\TestCase;

/**
 * QA Vendor-71. A vendor was emailed `Hi {StoreName} ,` with the braces and all.
 *
 * The seeded `advertisement_create` mail spells its placeholder `{StoreName}`; every other template
 * and the replacer spell it `{storeName}`, and the replacer matched case-sensitively. The data was
 * right all along -- the listener passes the advertisement's own store name -- it just never got
 * substituted. Placeholders are now matched without regard to case.
 */
class NotificationPlaceholderCaseTest extends TestCase
{
    /** Every placeholder the replacer knows, in the case it is documented in and in two others. */
    public function test_every_placeholder_is_filled_whatever_its_case(): void
    {
        $fill = fn (string $text) => NotificationText::format(
            value: $text,
            user_name: 'Una', store_name: 'Business', delivery_man_name: 'Dan',
            transaction_id: 'TX9', order_id: 77, add_id: 12,
        );

        foreach ([
            'userName' => 'Una', 'storeName' => 'Business', 'providerName' => 'Business',
            'deliveryManName' => 'Dan', 'riderName' => 'Dan', 'servicemanName' => 'Dan',
            'transactionId' => 'TX9', 'orderId' => '77', 'tripId' => '77', 'rideId' => '77',
            'bookingId' => '77', 'advertisementId' => '12',
        ] as $placeholder => $expected) {
            foreach ([$placeholder, ucfirst($placeholder), strtoupper($placeholder)] as $spelling) {
                $this->assertSame("Hi {$expected} ,", $fill("Hi {{$spelling}} ,"),
                    "{{$spelling}} must be filled");
            }
        }
    }

    public function test_text_that_is_not_a_placeholder_is_left_alone(): void
    {
        $text = 'Total {unknown} and {store} and {{storeName}';

        $this->assertSame('Total {unknown} and {store} and {Business', NotificationText::format($text, store_name: 'Business'));
    }

    public function test_nothing_is_substituted_without_a_value_to_substitute(): void
    {
        $this->assertSame('Hi {StoreName} ,', NotificationText::format('Hi {StoreName} ,'));
    }

    /** The reported mail, from the real template: the store's name, not the placeholder. */
    public function test_the_advertisement_created_mail_names_the_store(): void
    {
        if (! EmailTemplate::where('type', 'store')->where('email_type', 'advertisement_create')->exists()) {
            $this->markTestSkipped('the advertisement_create template is not seeded');
        }

        $body = (new AdversitementStatusMail('Business', 'advertisement_create', 55))->build()->viewData['body'];

        $this->assertStringContainsString('Business', $body);
        $this->assertStringNotContainsString('{StoreName}', $body, 'the placeholder must not reach the inbox');
        $this->assertStringNotContainsString('{storeName}', $body);
    }
}
