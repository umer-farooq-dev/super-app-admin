<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * QA Vendor-20: the mail a vendor gets when the admin approves one of their stores.
 *
 * `store/approve` and `store/deny` were serving two different events at once --
 * SendVendorAccountReviewNotification (the vendor's registration) and
 * SendStoreApplicationReviewNotification (one of their stores) -- so the body could only be
 * written for one of them, and it was written for registration: "Your registration is approved",
 * addressed to "Dear User", with the store name passed as a placeholder the body never used.
 *
 * Those two keep serving the vendor account. These two are the store's, so each can say what
 * actually happened. A vendor with five stores gets a mail that names the one that was approved.
 */
return new class extends Migration
{
    private const ROWS = [
        'store_approve' => [
            'title' => 'Your store is approved!',
            'body' => '<p>Dear {storeName},</p>'
                .'<p>&nbsp;</p>'
                .'<p>Good news &mdash; your store <strong>{storeName}</strong> has been approved by the admin and is now live.</p>'
                .'<p>&nbsp;</p>'
                .'<p>Customers can find it and start ordering right away. Sign in to your store panel to add your items, set your opening hours and check your first orders.</p>',
        ],
        'store_deny' => [
            'title' => 'Your store was not approved',
            'body' => '<p>Dear {storeName},</p>'
                .'<p>&nbsp;</p>'
                .'<p>Your store <strong>{storeName}</strong> has not been approved at this time.</p>'
                .'<p>&nbsp;</p>'
                .'<p>Open the store in your panel to read the reason the admin left, make the changes asked for, and contact the admin if anything is unclear.</p>',
        ],
    ];

    /** The demo host that shipped inside the seeded template bodies. */
    private const DEMO_URL = 'https://6ammart-admin.6amtech.com/store-panel/business-settings/store-setup';

    public function up(): void
    {
        // Copied from the store/approve row so a fresh template matches whatever branding this
        // installation already has, rather than hard-coding 6amMart's.
        $sample = DB::table('email_templates')->where('type', 'store')->where('email_type', 'approve')->first();

        foreach (self::ROWS as $emailType => $row) {
            if (DB::table('email_templates')->where('type', 'store')->where('email_type', $emailType)->exists()) {
                continue;
            }

            DB::table('email_templates')->insert([
                'type' => 'store',
                'email_type' => $emailType,
                'title' => $row['title'],
                'body' => $row['body'],
                'email_template' => $sample->email_template ?? 5,
                'footer_text' => $sample->footer_text ?? null,
                'copyright_text' => $sample->copyright_text ?? null,
                'button_name' => $sample->button_name ?? null,
                'button_url' => $sample->button_url ?? null,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // The seeded bodies link to 6amMart's own demo installation, so every vendor on every
        // deployment was sent to a site that is not theirs. Nothing sensible can be substituted
        // from here -- the store panel's address depends on how the install is hosted -- so the
        // paragraph carrying the link comes out.
        //
        // EmailTemplate is translatable (HasEmailTemplateAttributes -> translatedAttribute), and a
        // row for the current locale WINS over the column. The seeder wrote the English body into
        // `translations`, so the column alone is the wrong place to look -- both are swept.
        foreach (DB::table('email_templates')->get(['id', 'body']) as $template) {
            if ($template->body && str_contains($template->body, '6ammart-admin.6amtech.com')) {
                DB::table('email_templates')->where('id', $template->id)
                    ->update(['body' => self::withoutDemoLink($template->body), 'updated_at' => now()]);
            }
        }

        $rows = DB::table('translations')
            ->where('translationable_type', 'App\\Models\\EmailTemplate')
            ->where('key', 'body')
            ->where('value', 'like', '%6ammart-admin.6amtech.com%')
            ->get(['id', 'value']);

        foreach ($rows as $row) {
            DB::table('translations')->where('id', $row->id)
                ->update(['value' => self::withoutDemoLink($row->value)]);
        }
    }

    /** Drop the whole paragraph the demo link sits in, so no stranded "Click here" is left. */
    private static function withoutDemoLink(string $body): string
    {
        return preg_replace(
            '~<p>(?:(?!</p>).)*'.preg_quote(self::DEMO_URL, '~').'(?:(?!</p>).)*</p>~s',
            '',
            $body
        ) ?? $body;
    }

    public function down(): void
    {
        DB::table('email_templates')->where('type', 'store')
            ->whereIn('email_type', array_keys(self::ROWS))->delete();
        // The stripped demo link is not put back: it pointed at someone else's site.
    }
};
