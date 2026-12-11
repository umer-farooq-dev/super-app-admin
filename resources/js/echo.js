/**
 * The socket connection is opened only when the server says it is on.
 *
 * `websocket.status` is shared by HandleInertiaRequests and is already the
 * combined answer — the admin switch AND the server having connection details.
 * A 0 means no socket is opened at all: no handshake, no retry loop, no console
 * noise on an installation that does not run Reverb.
 *
 * Connection details come from the server rather than build-time VITE_* vars so
 * an admin can repoint the socket server without a rebuild.
 */

let echoInstance = null;

/** Initial Inertia props, read straight off the root element so this can run before React mounts. */
function sharedWebsocketConfig() {
    try {
        const el = document.getElementById('app');

        return el?.dataset?.page ? JSON.parse(el.dataset.page)?.props?.websocket ?? null : null;
    } catch {
        return null;
    }
}

function usable(config) {
    return Boolean(config) && Number(config.status) === 1 && Boolean(config.url) && Boolean(config.key);
}

/**
 * Returns the live Echo instance, or null when the socket is switched off.
 * Safe to call repeatedly — it connects at most once.
 */
export async function connectEcho(config = sharedWebsocketConfig()) {
    if (echoInstance) return echoInstance;

    if (!usable(config)) return null;

    const [{ default: Echo }, { default: Pusher }] = await Promise.all([
        import('laravel-echo'),
        import('pusher-js'),
    ]);

    window.Pusher = Pusher;

    // websocket_url carries the scheme but never the port — strip it and let
    // forceTLS decide ws:// vs wss://, the same split the mobile apps use.
    const host = String(config.url).replace(/^wss?:\/\//, '').replace(/\/+$/, '');
    const forceTLS = config.scheme === 'https';

    echoInstance = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS,
        enabledTransports: ['ws', 'wss'],
    });

    window.Echo = echoInstance;

    return echoInstance;
}

export function disconnectEcho() {
    echoInstance?.disconnect();
    echoInstance = null;
    delete window.Echo;
}

export function websocketEnabled(config = sharedWebsocketConfig()) {
    return usable(config);
}

// Connect on load only when the server says the socket is on.
connectEcho();
