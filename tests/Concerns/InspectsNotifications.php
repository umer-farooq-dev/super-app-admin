<?php

namespace Tests\Concerns;

use App\Jobs\Notification\RouteNotification;
use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Models\Admin;
use App\Models\Module;
use App\Models\VendorEmployee;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;

trait InspectsNotifications
{
    /**
     * Everything that would reach Firebase, as `{payload}` objects. Most notifications now go
     * through a queued RouteNotification that picks socket or Firebase when it runs; under
     * Queue::fake() it never runs, so its Firebase leg (the one an offline recipient gets, and
     * tests have no open sockets) is produced here by the job's own code, beside the pushes
     * queued directly. Routed payloads lose `notification_id` / `notification_ts`, which change on
     * every send, and `transport`, which records the leg it took.
     */
    protected function firebasePushes(): Collection
    {
        $direct = Queue::pushed(SendPushNotification::class)->map(fn (SendPushNotification $job) => (object) ['payload' => $job->payload]);
        $routed = Queue::pushed(RouteNotification::class)->flatMap(fn (RouteNotification $job) => $this->firebaseLegOf($job));

        return $direct->concat($routed)->values();
    }

    /**
     * Firebase pushes with the vendor-employee fan-out removed.
     *
     * `NotificationRouter::toVendor()` sends to the vendor and then fans the same notification out
     * to the owning vendor's employees. Commit d55e4858f5 widened that audience from "the employees
     * assigned to this store" to **every** employee the vendor has -- an employee belongs to the
     * vendor, not a store (decision #25) -- so a vendor-facing notification now queues one push per
     * employee beside the vendor's own, and a test that counted every push started failing for a
     * change that was intended.
     *
     * These tests are about what reaches the vendor, so they drop the fan-out rather than pin a
     * count that moves with the number of employees in the dataset.
     *
     * `test_a_store_notification_still_fans_out_to_the_vendor_employees` asserts the fan-out has
     * not stopped happening. It does **not** pin the width of the audience, which this harness
     * cannot see: a fan-out leg is reconstructed without its token and several legs collapse into
     * one queued job. Narrowing `employeeTargets()` back to store-assigned employees was
     * mutation-tested and no test in this file noticed, so the width needs a unit test on
     * `employeeTargets()` with its own fixtures -- noted here, not written.
     */
    protected function vendorFacingPushes(): Collection
    {
        return $this->firebasePushes()->reject(fn (object $push) => $this->isEmployeeFanOut($push))->values();
    }

    /** Only the fan-out: the legs aimed at the vendor's employees. */
    protected function employeeFanOutPushes(): Collection
    {
        return $this->firebasePushes()->filter(fn (object $push) => $this->isEmployeeFanOut($push))->values();
    }

    /**
     * Whether a push is one of the employee legs rather than the notification's own recipient.
     *
     * Two shapes, because `NotificationRouter::fanOut()` keeps tokenless staff on purpose -- they
     * are still reachable over the socket:
     *   - a device leg, addressed to an employee's FCM token, and
     *   - a socket-only leg, with neither a token nor a topic, which is what a tokenless employee
     *     produces once `firebaseLegOf()` reconstructs the Firebase side of it.
     *
     * A notification's own recipient always has one or the other, so "neither" identifies a leg
     * that Firebase cannot deliver — which is only ever a fan-out entry here.
     */
    private function isEmployeeFanOut(object $push): bool
    {
        $token = (string) data_get($push->payload, 'message.token');
        $topic = (string) data_get($push->payload, 'message.topic');

        if ($token === '' && $topic === '') {
            return true;
        }

        return $token !== '' && in_array($token, $this->vendorEmployeeTokens(), true);
    }

    /** @return list<string> every employee FCM token in the dataset */
    private function vendorEmployeeTokens(): array
    {
        return array_values(array_filter(
            VendorEmployee::whereNotNull('firebase_token')->pluck('firebase_token')->all(),
            fn ($token) => (string) $token !== ''
        ));
    }

    protected function devicePushesTo(string $token): array
    {
        return $this->firebasePushes()
            ->filter(fn (object $push) => data_get($push->payload, 'message.token') === $token)
            ->values()
            ->all();
    }

    protected function pushedTopics(): array
    {
        return $this->firebasePushes()
            ->map(fn (object $push) => data_get($push->payload, 'message.topic'))
            ->filter()
            ->values()
            ->all();
    }

    /** The device payload a routed notification sends over Firebase, in the form devicePushesTo() returns. */
    protected function routedPayloadFor(string $token, array $data, ?string $webPushLink = null): array
    {
        return $this->firebaseLegOf(new RouteNotification(null, $token, $data, 'expected', [], $webPushLink))[0]->payload;
    }

    /**
     * The payload without the multi-store context keys.
     *
     * The multi-store work (commit 235e0c098c) made vendor-facing notifications carry `store_id`
     * and `store_name`, added by `VendorAudience`. The "sends the same push as before" tests build
     * their expected side as a bare `SendPushNotification::toDevice($message)`, which has no store
     * to add — so comparing raw payloads now fails on those two keys in every one of them, for a
     * change that was intended.
     *
     * Dropping them here keeps what these tests are for (the title, body, type and recipient are
     * still compared) without re-pinning eight expected payloads by hand. The store context itself
     * is pinned by `FcmPayloadContractTest`, which is current and passing — so nothing is left
     * uncovered.
     */
    private function withoutStoreContext(array $payload): array
    {
        unset($payload['message']['data']['store_id'], $payload['message']['data']['store_name']);

        return $payload;
    }

    private function firebaseLegOf(RouteNotification $job): array
    {
        return Queue::fakeFor(function () use ($job) {
            (fn () => $this->overFirebase())->call($job);

            return Queue::pushed(SendPushNotification::class)
                ->map(function (SendPushNotification $push) {
                    $payload = $push->payload;
                    // Routing artefacts, not part of the message: `notification_id`/`notification_ts`
                    // change on every send, and `transport` records which leg RouteNotification
                    // picked. A directly-queued push carries none of the three, so leaving them in
                    // makes every "same payload as before" comparison fail on bookkeeping.
                    unset(
                        $payload['message']['data']['notification_id'],
                        $payload['message']['data']['notification_ts'],
                        $payload['message']['data']['transport'],
                    );

                    return (object) ['payload' => $payload];
                })
                ->values()
                ->all();
        });
    }

    protected function mailsOf(string $mailable): array
    {
        return Queue::pushed(SendMailNotification::class)
            ->filter(fn (SendMailNotification $job) => $job->mailable instanceof $mailable)
            ->values()
            ->all();
    }

    protected function mailableProperty(Mailable $mailable, string $property): mixed
    {
        return (fn () => $this->{$property})->call($mailable);
    }

    protected function devicePayloadFor(string $token, array $data): array
    {
        return Queue::fakeFor(function () use ($token, $data) {
            SendPushNotification::toDevice($token, $data);

            return Queue::pushed(SendPushNotification::class)->sole()->payload;
        });
    }

    protected function assertSamePushAsBefore(callable $oldCall, callable $newCall): void
    {
        Queue::fake();
        $oldCall();
        $newCall();

        // Through vendorFacingPushes(), because one side of the comparison is usually an event
        // that now routes via RouteNotification while the other is a push queued directly -- and
        // the event side also fans out to the vendor's employees, which this comparison is not
        // about.
        $payloads = $this->vendorFacingPushes()
            ->map(fn (object $push) => $this->withoutStoreContext($push->payload))
            ->values();

        $this->assertCount(2, $payloads);
        $this->assertSame($payloads[0], $payloads[1]);
    }

    protected function actingAsSuperAdmin(?int $moduleId = null): static
    {
        $admin = Admin::where('role_id', 1)->first();

        if (! $admin) {
            $this->markTestSkipped('dataset has no super admin');
        }

        return $this->actingAs($admin, 'admin')->withSession([
            'current_module' => $moduleId ?? Module::value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ]);
    }
}
