<?php

namespace App\Events;

/**
 * One call to a paid map endpoint — autocomplete, place details, geocode, distance matrix or
 * directions.
 *
 * The route lookups behind live tracking already report themselves through LiveTrack's own event.
 * These five did not, which meant the highest-volume customer-side calls were the only ones with
 * no cost record at all: autocomplete fires on every keystroke while a passenger types a
 * destination.
 */
final class MapApiCalled
{
    public function __construct(
        public readonly string $api,
        public readonly bool $fromCache,
        public readonly ?string $error = null,
    ) {
    }

    public function billed(): bool
    {
        return ! $this->fromCache;
    }
}
