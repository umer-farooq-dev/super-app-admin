<?php

namespace App\Support\Notification\Reverb;

use App\Services\System\BusinessSettingService;
use Illuminate\Support\Facades\Cache;
use Pusher\Pusher;

/**
 * The Reverb counterpart of FcmCredentials: everything needed to talk to the
 * socket server, resolved in one place.
 *
 * Reverb speaks the Pusher HTTP protocol, so the already-installed Pusher client
 * is what reads channel occupancy. Broadcasting itself still goes through
 * Laravel's broadcast manager — this client is only used for the presence probe.
 */
class ReverbCredentials
{
    private const SWITCH_CACHE_KEY = 'reverb_switch';

    private static ?Pusher $client = null;

    /**
     * Admin has to have switched the connection on *and* the connection details
     * have to be present. Either one missing means every send falls back to FCM,
     * which is the behaviour an installation without a socket server needs.
     */
    public static function enabled(): bool
    {
        return self::switchedOn() && self::configured();
    }

    /**
     * Read through a short shared cache rather than BusinessSettingService's
     * per-process static.
     *
     * The routing decision is made inside a queue worker, which is a long-lived
     * process. `BusinessSetting::saved` clears those statics in php-fpm when an
     * admin saves — the worker never sees that event, so without this it would
     * keep broadcasting for hours after the switch was turned off, until someone
     * ran `queue:restart`.
     *
     * findValue() queries the table directly, so the static is bypassed entirely;
     * the short TTL keeps that to one small query per worker per window.
     */
    public static function switchedOn(): bool
    {
        $ttl = (int) config('notification.reverb.switch_ttl', 10);

        if ($ttl <= 0) {
            return self::readSwitch();
        }

        try {
            return (bool) Cache::remember(self::SWITCH_CACHE_KEY, $ttl, static fn () => self::readSwitch());
        } catch (\Throwable) {
            return self::readSwitch();
        }
    }

    private static function readSwitch(): bool
    {
        return (int) app(BusinessSettingService::class)->findValue('websocket_status') === 1;
    }

    public static function configured(): bool
    {
        $connection = self::connection();

        return filled($connection['key'] ?? null)
            && filled($connection['secret'] ?? null)
            && filled($connection['app_id'] ?? null)
            && filled(data_get($connection, 'options.host'));
    }

    public static function connection(): array
    {
        return (array) config('broadcasting.connections.reverb', []);
    }

    /**
     * Memoised for the life of the process. The client holds no connection of its
     * own — it builds one HTTP request per call — so reusing it is free.
     */
    public static function client(): ?Pusher
    {
        if (self::$client !== null) {
            return self::$client;
        }

        if (! self::configured()) {
            return null;
        }

        $connection = self::connection();
        $options = (array) ($connection['options'] ?? []);

        try {
            return self::$client = new Pusher(
                (string) $connection['key'],
                (string) $connection['secret'],
                (string) $connection['app_id'],
                [
                    'host' => (string) data_get($options, 'host'),
                    'port' => (int) data_get($options, 'port', 6001),
                    'scheme' => (string) data_get($options, 'scheme', 'http'),
                    'useTLS' => (bool) data_get($options, 'useTLS', false),
                    'timeout' => self::timeout(),
                ],
            );
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * What a browser or app needs to open a socket, resolved server side.
     *
     * `status` is the combined answer, not just the admin toggle: a client is
     * told "off" when the switch is off *or* the server has no connection
     * details, so it never opens a socket that cannot work.
     *
     * Key and scheme come from config(), not env(), because env() returns null
     * once config:cache has run — which is every production deploy.
     */
    public static function clientConfig(): array
    {
        $settings = app(BusinessSettingService::class);
        $connection = self::connection();

        $url = (string) ($settings->value('websocket_url') ?? '');

        return [
            'status' => self::enabled() ? 1 : 0,
            'url' => $url,
            'port' => (int) ($settings->value('websocket_port') ?? 6001),
            'key' => (string) ($connection['key'] ?? ''),
            'scheme' => self::schemeFor($url, (string) data_get($connection, 'options.scheme', 'http')),
        ];
    }

    /**
     * An explicit scheme on the admin's websocket URL wins over REVERB_SCHEME.
     *
     * The two are separate knobs — the URL is set per installation from Business
     * Settings, REVERB_SCHEME from the environment — and clients derive TLS from
     * `scheme`, not from the URL. When they disagree, an admin who sets
     * `wss://` gets a plain ws:// connection and, from an HTTPS page, a silent
     * mixed-content block. Taking the URL as the statement of intent removes that
     * trap; REVERB_SCHEME remains the fallback when the URL carries no prefix.
     */
    private static function schemeFor(string $url, string $fallback): string
    {
        return match (true) {
            str_starts_with($url, 'wss://'), str_starts_with($url, 'https://') => 'https',
            str_starts_with($url, 'ws://'), str_starts_with($url, 'http://') => 'http',
            default => $fallback,
        };
    }

    public static function timeout(): int
    {
        return (int) config('notification.reverb.timeout', 2);
    }

    public static function presenceTtl(): int
    {
        return (int) config('notification.reverb.presence_ttl', 5);
    }

    /** Only used by tests and by a settings change that re-points the server. */
    public static function flush(): void
    {
        self::$client = null;
        Cache::forget(self::SWITCH_CACHE_KEY);
    }
}
