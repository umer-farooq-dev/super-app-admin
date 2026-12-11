<?php

use App\Broadcasting\ConversationChannel;
use App\Broadcasting\DmLocationChannel;
use App\Models\VendorEmployee;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
}, ['guards' => ['api', 'web']]);

/*
 * The riders' shared location bus. Riders subscribe and push `client-location-update`
 * client events onto it; HandleClientMessage picks those up on the socket server and
 * identifies the sender from the token inside the event payload, not from the channel.
 *
 * Registered as `user-location`, which is the wire name `private-user-location` that
 * the rider app and HandleClientMessage both already use -- Laravel strips the
 * `private-` prefix before matching. It used to be registered as
 * `private-user.location`, which could never match: the prefix was doubled and the dot
 * was a hyphen on the wire. The second parameter is gone too; the name carries no
 * `{placeholder}`, so Laravel passes only the user and asking for more raised an
 * ArgumentCountError even when the name did line up.
 *
 * `true` keeps what was intended here: any authenticated rider may join. Laravel
 * refuses a private channel outright when no user resolves, which is what the
 * rider-auth endpoint establishes before calling Broadcast::auth().
 */
// `delivery_men` so /broadcasting/auth/delivery-man can authorise it; the default `web` guard
// it fell back to never sees that rider, and the subscription was refused with 403.
Broadcast::channel('user-location', function ($user) {
    return true;
}, ['guards' => ['delivery_men', 'web']]);

Broadcast::channel('dm_location_.{id}',DmLocationChannel::class);



/*
 * Per-recipient notification channels. The notification router probes these for
 * occupancy and broadcasts on them; nothing else uses them. One per actor type
 * because the three guards resolve to different models with their own id space.
 */
Broadcast::channel('notifications.customer.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
}, ['guards' => ['api', 'web', 'customer']]);

Broadcast::channel('notifications.deliveryman.{id}', function ($deliveryMan, $id) {
    return (int) $deliveryMan->id === (int) $id;
}, ['guards' => ['delivery_men']]);

Broadcast::channel('notifications.vendor.{id}', function ($vendor, $id) {
    return (int) $vendor->id === (int) $id;
}, ['guards' => ['vendor']]);

/*
 * Servicemen and vendor staff. Added so their fan-out notifications can be
 * presence-routed like everyone else's; until their apps actually subscribe the
 * probe answers "offline" and they keep getting the FCM they get today.
 *
 * A serviceman arrives through ServicemanTokenIsValid, which logs it into the
 * `serviceman` guard; a vendor employee arrives through VendorTokenIsValid with
 * `vendorType: employee`, and broadcasting/auth/vendor primes the
 * `vendor_employee` guard from what that middleware resolved.
 */
Broadcast::channel('notifications.serviceman.{id}', function ($serviceman, $id) {
    return (int) $serviceman->id === (int) $id;
}, ['guards' => ['serviceman']]);

Broadcast::channel('notifications.employee.{id}', function ($employee, $id) {
    return (int) $employee->id === (int) $id;
}, ['guards' => ['vendor_employee']]);

/*
 * A chat thread. Both parties subscribe while the thread is open; the per-recipient
 * notification channels above only announce that something happened.
 * Each actor arrives on its own guard, so all four are offered here.
 */
Broadcast::channel('conversation.{id}', ConversationChannel::class, [
    'guards' => ['api', 'delivery_men', 'vendor', 'vendor_employee', 'admin', 'web'],
]);

/*
 * A party's inbox feed — every conversation change they are involved in, so the
 * chat list updates its badge, preview and ordering live without opening the
 * thread. One per actor; the owner id must match the authenticated party.
 */
Broadcast::channel('chat-list.customer.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
}, ['guards' => ['api', 'web', 'customer']]);

Broadcast::channel('chat-list.deliveryman.{id}', function ($deliveryMan, $id) {
    return (int) $deliveryMan->id === (int) $id;
}, ['guards' => ['delivery_men']]);

/*
 * Every store of a vendor broadcasts to the one vendor feed (ChatListBroadcaster reads
 * `vendor_id` off the party), so an employee listens there too -- on their employer's id, not
 * their own. Without this they saw no live inbox update at all (Part 1 D6).
 */
Broadcast::channel('chat-list.vendor.{id}', function ($party, $id) {
    $vendorId = $party instanceof VendorEmployee ? $party->vendor_id : $party->id;

    return (int) $vendorId === (int) $id;
}, ['guards' => ['vendor', 'vendor_employee']]);

/*
 * Shared admin feed: conversations store the admin side as the sentinel 0, so
 * there is no per-admin id to route to. Any authenticated admin may listen.
 */
Broadcast::channel('chat-list.admin', function ($admin) {
    return $admin !== null;
}, ['guards' => ['admin', 'web']]);
