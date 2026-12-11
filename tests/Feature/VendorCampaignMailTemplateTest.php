<?php

namespace Tests\Feature;

use App\Mail\VendorCampaignRequestMail;
use App\Models\EmailTemplate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class VendorCampaignMailTemplateTest extends TestCase
{
    use DatabaseTransactions;

    public function test_each_campaign_status_is_mailed_its_own_template(): void
    {
        $titles = [];

        foreach (['pending' => 'campaign_request', 'approved' => 'campaign_approve', 'denied' => 'campaign_deny'] as $status => $type) {
            $template = EmailTemplate::where('type', 'store')->where('email_type', $type)->first();

            if (! $template) {
                $this->markTestSkipped("no {$type} template in this database");
            }

            $titles[$status] = $template->title;
        }

        $this->assertCount(3, array_unique($titles), 'the three templates need different titles for this test to tell them apart');

        foreach ($titles as $status => $title) {
            $html = (new VendorCampaignRequestMail('Organic Shop', $status))->render();

            $this->assertStringContainsString($title, strip_tags($html), "the {$status} mail used the wrong template");
        }
    }
}
