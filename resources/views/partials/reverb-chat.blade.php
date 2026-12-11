{{--
    Loads the socket client for the legacy admin / vendor chat panels.

    Only emitted when the WebSocket switch is on and the server is configured, so
    a panel on an install without Reverb carries no extra script and makes no
    connection. Connection details come from ReverbCredentials::clientConfig() —
    the same source the storefront uses — not from a .env read in a view, so an
    admin can re-point the socket server without a rebuild.

    The panel speaks the Pusher protocol directly (pusher-js), the way Reverb
    expects, rather than pulling laravel-echo into the mix bundle it is not part
    of. The matching 8.x CDN build is used so the protocol version lines up with
    the pusher-js the storefront bundles.
--}}
@php($reverbChat = \App\Support\Notification\Reverb\ReverbCredentials::clientConfig())
@if(($reverbChat['status'] ?? 0) === 1)
    <script>window.__reverbChat = @json($reverbChat);</script>
    <script src="https://js.pusher.com/8.4.0/pusher.min.js"></script>
@endif
