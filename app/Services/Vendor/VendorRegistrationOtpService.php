<?php

namespace App\Services\Vendor;

use App\Services\Customer\PhoneVerificationService;
use App\Support\Notification\Sms;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The one-time code that stands between filling the vendor sign-up form and getting an account.
 *
 * It rides on `phone_verifications`, the same table the customer flow uses, so a vendor gets the
 * resend interval, the hit counter and the temporary block for free rather than a second, weaker
 * copy of all three. The code itself is the system's own: `generateOtpCode()`, the six digits
 * every other account-verification code in the project is made of. A vendor and a customer on
 * one install are verified to the same standard, and the demo code is the one already documented.
 */
class VendorRegistrationOtpService
{
    /** The code a demo or test install always issues, so the flow can be walked without an SMS. */
    public const DEMO_CODE = STATIC_OTP_CODE;

    /** How many boxes the sign-up screen draws. */
    public const LENGTH = 6;

    /** How long a vendor has to wait before asking for another code. */
    private const RESEND_SECONDS = 60;

    /** Wrong guesses allowed before the phone is put on a timeout. */
    private const MAX_ATTEMPTS = 5;

    /** How long that timeout lasts. */
    private const BLOCK_SECONDS = 600;

    /** How long a code stays usable after it was issued. Matches the sign-up screens' "2 min". */
    private const EXPIRY_SECONDS = 120;

    public function __construct(private PhoneVerificationService $verifications) {}

    /**
     * Issue a code for this phone and text it over.
     *
     * @return array{sent: bool, message: string, retry_after?: int}
     */
    public function send(string $phone): array
    {
        $existing = $this->verifications->findByPhone($phone);

        if ($existing && ($wait = $this->secondsLeft($existing->updated_at, self::RESEND_SECONDS)) > 0) {
            return [
                'sent' => false,
                'retry_after' => $wait,
                'message' => translate('messages.Please try again after').' '.$wait.' '.translate('messages.seconds'),
            ];
        }

        $code = $this->code();

        $this->verifications->upsertForPhone($phone, [
            'token' => $code,
            'otp_hit_count' => 0,
            'is_temp_blocked' => 0,
            'temp_block_time' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // A demo install never has a working gateway, and failing there would leave the vendor
        // staring at a code box nothing can fill.
        if ($this->isDemo()) {
            return ['sent' => true, 'message' => translate('OTP successfully sent')];
        }

        if (Sms::deliver($phone, $code) !== 'success') {
            // The code was stored, so let them ask again straight away instead of serving a
            // minute of silence for a message that never left.
            $this->verifications->upsertForPhone($phone, ['updated_at' => now()->subSeconds(self::RESEND_SECONDS)]);

            return ['sent' => false, 'message' => translate('Failed to send OTP')];
        }

        return ['sent' => true, 'message' => translate('OTP successfully sent')];
    }

    /**
     * Is this the code that was issued, without spending it?
     *
     * The modal asks this so a mistyped digit is answered in place instead of posting the form
     * and bouncing the vendor back to an empty one -- the photo they picked and the pin they
     * dropped would not survive that round trip. The code is still spent by verify() on the
     * submit that follows, so this does not weaken anything: it only moves where the vendor
     * finds out.
     *
     * @return array{verified: bool, message: string}
     */
    public function check(string $phone, ?string $code): array
    {
        return $this->match($phone, $code, consume: false);
    }

    /**
     * Is this the code that was issued? A correct one is spent in the process -- it cannot be
     * replayed to register a second account.
     *
     * @return array{verified: bool, message: string}
     */
    public function verify(string $phone, ?string $code): array
    {
        return $this->match($phone, $code, consume: true);
    }

    private function match(string $phone, ?string $code, bool $consume): array
    {
        if (blank($code)) {
            return ['verified' => false, 'message' => translate('messages.OTP is required')];
        }

        $record = $this->verifications->findHostScopedByPhone($phone);

        if (! $record) {
            return ['verified' => false, 'message' => translate('Please request an OTP first')];
        }

        if ($record->temp_block_time && ($wait = $this->secondsLeft($record->temp_block_time, self::BLOCK_SECONDS)) > 0) {
            return [
                'verified' => false,
                'message' => translate('messages.Please try again after').' '.$this->humanSeconds($wait),
            ];
        }

        // `created_at` is the moment the code was issued and nothing else moves it: send() sets it,
        // and the wrong-guess and block writes go through updateOrInsert with their own keys only,
        // so neither extends the code's life. Checked before the comparison on purpose -- a guess
        // against a dead code is answered "expired" and does not spend an attempt, because the
        // counter is there to stop guessing a code that still works.
        if ($this->secondsLeft($record->created_at, self::EXPIRY_SECONDS) <= 0) {
            return ['verified' => false, 'message' => translate('OTP expired. Please request a new one')];
        }

        if ((string) $record->token === (string) $code) {
            if ($consume) {
                $record->delete();
            }

            return ['verified' => true, 'message' => translate('OTP verification successful')];
        }

        return ['verified' => false, 'message' => $this->countWrongGuess($phone, $record)];
    }

    /**
     * Charge a wrong guess against the phone, and start the timeout once there have been too
     * many. The counter is reset by the block, so a vendor who waits it out gets a clean slate.
     */
    private function countWrongGuess(string $phone, mixed $record): string
    {
        if ((int) $record->otp_hit_count + 1 >= self::MAX_ATTEMPTS) {
            $this->verifications->upsertForPhone($phone, [
                'otp_hit_count' => 0,
                'is_temp_blocked' => 1,
                'temp_block_time' => now(),
                'updated_at' => now(),
            ]);

            return translate('messages.Too many attempts').' '.translate('messages.Please try again after')
                .' '.$this->humanSeconds(self::BLOCK_SECONDS);
        }

        $this->verifications->upsertForPhone($phone, [
            'otp_hit_count' => DB::raw('otp_hit_count + 1'),
            'updated_at' => now(),
        ]);

        return translate('messages.OTP is not matched');
    }

    /** The project's own six-digit code -- fixed on a test or demo install, random on a live one. */
    private function code(): string
    {
        return generateOtpCode();
    }

    /** `isStaticOtpMode()` is the project's own switch for test and demo installs. */
    private function isDemo(): bool
    {
        return isStaticOtpMode();
    }

    private function secondsLeft(mixed $since, int $window): int
    {
        $elapsed = Carbon::parse($since)->diffInSeconds();

        return $elapsed >= $window ? 0 : (int) round($window - $elapsed);
    }

    private function humanSeconds(int $seconds): string
    {
        return $seconds >= 60
            ? (int) ceil($seconds / 60).' '.translate('messages.minutes')
            : $seconds.' '.translate('messages.seconds');
    }
}
