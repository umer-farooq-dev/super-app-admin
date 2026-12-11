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

class VendorSelfRegistration extends Mailable implements ShouldQueue
{
    use BuildsTemplatedMail, Queueable, QueueableMailable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    protected $status;

    protected $name;

    /**
     * Which decision this mail is about: the vendor's own registration, or one of their stores.
     *
     * Both events used to land on the `approve` / `deny` templates, so the body could only be
     * written for one of them and was written for registration -- a vendor with five stores got
     * "your registration is approved" when the fifth was let through (QA Vendor-20).
     */
    protected string $audience;

    public function __construct($status, $name, string $audience = 'vendor')
    {
        $this->status = $status;
        $this->name = $name;
        $this->audience = $audience;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $status = $this->status;
        $store = $this->audience === 'store';

        if ($status == 'approved') {
            $emailType = $store ? 'store_approve' : 'approve';
        } elseif ($status == 'denied') {
            $emailType = $store ? 'store_deny' : 'deny';
        } else {
            $emailType = 'registration';
        }

        $data = EmailTemplate::where('type', 'store')->where('email_type', $emailType)->first();

        // An installation whose templates predate the store rows falls back to the vendor pair
        // rather than sending a mail with no template at all.
        if (! $data && $store) {
            $data = EmailTemplate::where('type', 'store')
                ->where('email_type', $status == 'denied' ? 'deny' : 'approve')->first();
        }
        $url = '';
        $store_name = $this->name;

        return $this->templatedMail(
            template: $data,
            fallbackTemplate: 5,
            subject: $data->title ?? translate('New store registration'),
            placeholders: [
                'store_name' => $store_name ?? '',
            ],
            viewData: ['url' => $url],
        );
    }
}
