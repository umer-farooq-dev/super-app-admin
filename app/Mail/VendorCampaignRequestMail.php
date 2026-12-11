<?php

namespace App\Mail;

use App\Models\EmailTemplate;
use App\Mail\Concerns\BuildsTemplatedMail;
use App\Mail\Concerns\QueueableMailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Support\Notification\NotificationText;
use App\Services\System\BusinessSettingService;

class VendorCampaignRequestMail extends Mailable implements ShouldQueue
{
    use BuildsTemplatedMail, Queueable, QueueableMailable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    protected $name;

    protected $status;

    public function __construct($name, $status)
    {
        $this->name = $name;
        $this->status = $status;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        // Each status has its own template; the old branches looked the other two up and threw them
        // away, so a rejected or pending request was mailed the "Approved" text.
        $emailType = [
            'pending' => 'campaign_request',
            'denied' => 'campaign_deny',
        ][$this->status] ?? 'campaign_approve';
        $store_name = $this->name;

        return $this->templatedMail(
            template: EmailTemplate::where('type', 'store')->where('email_type', $emailType)->first(),
            fallbackTemplate: 1,
            subject: translate('Store campaign request'),
            placeholders: [
                'store_name' => $store_name ?? '',
            ],
        );
    }
}
