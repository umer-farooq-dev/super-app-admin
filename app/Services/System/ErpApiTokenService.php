<?php

namespace App\Services\System;

use App\Models\ErpApiToken;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * ERP integration tokens on the third-party settings screen (doc section 61).
 *
 * `create()` is the only place that ever holds the plaintext secret: the row stores a sha256 of it,
 * so the caller must hand both back to the screen on the same response or the secret is gone.
 */
class ErpApiTokenService
{
    /** Newest first, optionally narrowed by name or webhook url. */
    public function getAdminList(?string $search = null): Collection
    {
        $search = trim((string) $search);

        return ErpApiToken::when($search !== '', function ($query) use ($search) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('webhook_url', 'like', '%'.$search.'%');
            });
        })->latest()->get();
    }

    /**
     * Issues a token and returns the credentials in the clear, once.
     *
     * @return array{api_key: string, api_secret: string}
     */
    public function create(string $name, string $webhookUrl): array
    {
        $apiKey = Str::random(48);
        $apiSecret = Str::random(64);

        ErpApiToken::create([
            'name' => $name,
            'api_key' => $apiKey,
            'api_secret' => hash('sha256', $apiSecret),
            'webhook_url' => $webhookUrl,
        ]);

        return ['api_key' => $apiKey, 'api_secret' => $apiSecret];
    }

    /** An empty url clears the column rather than storing `''`. */
    public function updateWebhook(ErpApiToken $token, ?string $webhookUrl): bool
    {
        return $token->update(['webhook_url' => $webhookUrl ?: null]);
    }

    public function revoke(ErpApiToken $token): bool
    {
        return $token->update(['is_active' => false]);
    }

    public function delete(ErpApiToken $token): bool
    {
        return (bool) $token->delete();
    }
}
