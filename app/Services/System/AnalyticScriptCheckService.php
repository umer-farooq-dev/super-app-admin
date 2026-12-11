<?php

namespace App\Services\System;

use App\Models\AnalyticScript;
use Illuminate\Support\Facades\Http;
use Throwable;

class AnalyticScriptCheckService
{
    private const FORMATS = [
        'google_analytics' => '/^G-[A-Z0-9]{6,12}$/',
        'google_tag_manager' => '/^GTM-[A-Z0-9]{4,10}$/',
        'linkedin_insight' => '/^\d{4,12}$/',
        'meta_pixel' => '/^\d{14,17}$/',
        'pinterest_tag' => '/^\d{10,16}$/',
        'snapchat_tag' => '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i',
        'tiktok_tag' => '/^[A-Z0-9]{18,22}$/',
        'twitter_tag' => '/^[a-z0-9]{4,8}$/i',
    ];

    private const GTM_URL = 'https://www.googletagmanager.com/gtm.js';

    private const GTAG_URL = 'https://www.googletagmanager.com/gtag/js';

    public function run(): array
    {
        $saved = AnalyticScript::select(['type', 'script_id', 'is_active'])->get()->keyBy('type');

        return collect(array_keys(self::FORMATS))
            ->mapWithKeys(fn (string $type) => [$type => $this->check($type, $saved->get($type))])
            ->all();
    }

    private function check(string $type, ?AnalyticScript $script): array
    {
        $id = (string) $script?->script_id;

        if (trim($id) === '') {
            return $this->result('not_set');
        }

        if (preg_match('/<\s*script|<\s*noscript|https?:\/\//i', $id)) {
            return $this->result('fail', 'pasted_script');
        }

        if ($id !== trim($id)) {
            return $this->result('fail', 'whitespace');
        }

        if (! preg_match(self::FORMATS[$type], $id)) {
            return $this->result('fail', 'format');
        }

        $known = match ($type) {
            'google_tag_manager' => $this->gtmContainerPublished($id),
            'google_analytics' => $this->ga4StreamKnown($id),
            default => true,
        };

        if ($known === null) {
            return $this->result('fail', 'no_response');
        }

        if ($known === false) {
            return $this->result('fail', $type === 'google_tag_manager' ? 'unknown_container' : 'unknown_stream');
        }

        return $this->result($script->is_active ? 'pass' : 'off');
    }

    private function gtmContainerPublished(string $id): ?bool
    {
        $body = $this->fetch(self::GTM_URL, $id);

        return $body === null ? null : ! str_contains($body, '"macros":[]');
    }

    private function ga4StreamKnown(string $id): ?bool
    {
        $body = $this->fetch(self::GTAG_URL, $id);

        return $body === null ? null : (str_contains($body, '__set_product_settings') || str_contains($body, '__ccd_ga_regscope'));
    }

    private function fetch(string $url, string $id): ?string
    {
        try {
            $response = Http::timeout(10)->get($url, ['id' => $id]);
        } catch (Throwable $exception) {
            return null;
        }

        return $response->successful() ? $response->body() : null;
    }

    private function result(string $state, ?string $detail = null): array
    {
        return ['state' => $state, 'detail' => $detail];
    }
}
