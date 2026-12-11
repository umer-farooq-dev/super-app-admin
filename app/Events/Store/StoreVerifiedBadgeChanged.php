<?php

namespace App\Events\Store;

use App\Models\Store;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

class StoreVerifiedBadgeChanged
{
    use Dispatchable;

    /**
     * One id per toggle. The notification id is a hash of what the notification says, so a
     * verify -> unverify -> verify sent the second "verified" with the first one's id and the app,
     * which shows each id once, dropped it. Made here, once, so every transport of this one
     * change -- and a retried listener -- shares it.
     */
    public readonly string $occurrence;

    public function __construct(
        public readonly Store $store,
        public readonly bool $verified,
    ) {
        $this->occurrence = (string) Str::uuid();
    }
}
