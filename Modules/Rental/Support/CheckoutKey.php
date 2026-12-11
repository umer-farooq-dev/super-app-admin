<?php

namespace Modules\Rental\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Which of a customer's checkout drafts a request is about. A client sends a `checkoutKey` header,
 * generated once per device or browser and kept, so web and app each keep a draft of their own and
 * booking on one leaves the other alone. No key — every build released before 31 Oct — is the one
 * shared draft, null in the column.
 */
final class CheckoutKey
{
    public const HEADER = 'checkoutKey';

    /** A malformed key is ignored rather than refused: the client falls back to the shared draft. */
    public static function fromRequest(Request $request): ?string
    {
        $key = trim((string) $request->header(self::HEADER));

        return preg_match('/^[A-Za-z0-9._-]{1,64}$/', $key) ? $key : null;
    }

    /** Scopes a draft query to one key; null matches the shared draft only, not every key. */
    public static function scope(Builder $query, ?string $key, string $column = 'checkout_key'): Builder
    {
        return $key === null ? $query->whereNull($column) : $query->where($column, $key);
    }
}
