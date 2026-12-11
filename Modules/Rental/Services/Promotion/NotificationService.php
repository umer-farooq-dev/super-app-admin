<?php

namespace Modules\Rental\Services\Promotion;

use App\CentralLogics\Helpers;
use App\Jobs\Notification\SendPushNotification;
use App\Models\Notification;
use App\Models\Zone;
use App\Rules\ImageFile;
use App\Support\Storage\FileStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The admin rental push-notification screen (doc section 92).
 *
 * **Not** `App\Services\System\NotificationService`, which serves the core screen and the three
 * app feeds. Its `getAddData()` / `getUpdateData()` / `getTopic()` are close to these, and three
 * differences keep them apart:
 *
 *  - this screen stores `tergat` as **`provider`** when the form says `store`, while the topic it
 *    pushes to is still `..._store`; the core one stores what the form sent;
 *  - its topic map covers `customer` and `store` only. The core map also has `deliveryman` and
 *    `rider`, and this screen's own form offers neither -- so those two audiences simply cannot be
 *    sent from here, and asking for one fails the whole send (see the note in `topic()`);
 *  - the image is turned into a **full URL on the model in memory**, after saving, so the push
 *    payload carries a URL while the column keeps the filename. The core one does not.
 *
 * `notifications` has no module column, so this screen lists the push notifications sent to the two
 * audiences its form offers, customer and provider, the core screen's included.
 */
class NotificationService
{
    private const IMAGE_DIR = 'notification/';

    /** Everything `rental::admin.push-notification.list` prints. */
    public function adminScreen(Request $request): array
    {
        return [
            'notifications' => $this->adminQuery($request)->paginate(config('default_pagination')),
            'zones' => $this->activeZones(),
        ];
    }

    /** Everything `rental::admin.push-notification.edit` prints. */
    public function adminEditScreen(Notification $notification): array
    {
        $notification->loadMissing('storage');

        return [
            'notification' => $notification,
            'zones' => $this->activeZones(),
        ];
    }

    public function adminExportRows(Request $request): Collection
    {
        return $this->adminQuery($request)->get();
    }

    private function activeZones()
    {
        return Zone::where('status', 1)->get(['id', 'name']);
    }

    private function adminQuery(Request $request): mixed
    {
        $words = explode(' ', $request['search'] ?? '');

        return Notification::withStorage()->with('zone')
            ->whereIn('tergat', ['customer', 'provider'])
            ->when($request['search'], fn ($query) => $query->where(function ($group) use ($words) {
                foreach ($words as $word) {
                    $group->orWhere('title', 'like', "%{$word}%");
                }
            }))
            ->latest();
    }

    /**
     * The rules.
     *
     * `tergat` is only `required`, with no `in:` list, so an audience this screen cannot push to
     * passes validation and fails later in `topic()` -- which the form prevents by offering two
     * options. `max:191` and `max:1000` match the two columns.
     *
     * @return array{0: array, 1: array}
     */
    public function adminRules(): array
    {
        return [[
            'notification_title' => 'required|max:191',
            'description' => 'required|max:1000',
            'tergat' => 'required',
            'zone' => 'required',
            'image' => ImageFile::rules('nullable'),
        ], []];
    }

    /**
     * Save the notification and send it, in one transaction. Passing none creates one.
     *
     * The push is dispatched inside the transaction, and `SendPushNotification` defers the actual
     * enqueue to after the commit -- so a failed save sends nothing, and a failed send (an audience
     * `topic()` cannot map) rolls the row back. Both are current behaviour; the caller turns the
     * exception into its toast.
     */
    public function adminSave(Request $request, ?Notification $notification = null): Notification
    {
        return DB::transaction(function () use ($request, $notification) {
            $creating = $notification === null;
            $notification ??= new Notification();

            if ($request->hasFile('image')) {
                $notification->image = $creating
                    ? FileStorage::upload(self::IMAGE_DIR, $request->file('image'))
                    : FileStorage::update(self::IMAGE_DIR, $notification->image, $request->file('image'));
            }

            $notification->title = $request->notification_title;
            $notification->description = $request->description;
            // The form says `store`, the column says `provider`; the topic below still says store.
            $notification->tergat = $request->tergat == 'store' ? 'provider' : $request->tergat;
            $notification->status = 1;
            $notification->zone_id = $request->zone == 'all' ? null : $request->zone;
            $notification->save();

            // In memory only, after the save: the push payload carries the URL, the column the
            // filename.
            if ($notification?->image) {
                $notification->image = $notification->image_full_url;
            }

            SendPushNotification::toTopic(
                data: $notification->only(['title', 'description', 'image', 'zone_id']),
                topic: $this->topic($request),
                type: 'general',
                context: ['occurrence' => $notification->id]
            );

            return $notification;
        });
    }

    /**
     * The FCM topic to push to.
     *
     * Reads the **form's** `tergat`, not the stored one, so a provider notification goes to
     * `..._store`. Only `customer` and `store` are mapped: anything else -- which the form cannot
     * send -- is an undefined key, this returns null against a `string` return type, and the
     * caller's `catch (Throwable)` turns the whole save into "Failed to sent notification".
     * Unchanged.
     */
    public function topic(Request $request): string
    {
        $topicAllZone = [
            'customer' => 'all_zone_customer',
            'store' => 'all_zone_store',
        ];

        $topicZoneWise = [
            'customer' => 'zone_'.$request->zone.'_customer',
            'store' => 'zone_'.$request->zone.'_store',
        ];

        return $request->zone == 'all' ? $topicAllZone[$request->tergat] : $topicZoneWise[$request->tergat];
    }

    public function adminToggleStatus(Notification $notification): void
    {
        $notification->update(['status' => ! $notification->status]);
    }

    public function adminDelete(Notification $notification): void
    {
        if ($notification->image) {
            Helpers::check_and_delete(self::IMAGE_DIR, $notification->image);
        }

        $notification?->delete();
    }
}
