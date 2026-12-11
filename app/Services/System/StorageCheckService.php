<?php

namespace App\Services\System;

use App\CentralLogics\Helpers;
use Aws\Exception\AwsException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class StorageCheckService
{
    private const DIR = 'connection-test';

    public function run(): array
    {
        $credentials = Helpers::get_business_settings('s3_credential');
        $configured = is_array($credentials) && ! empty($credentials['key']) && ! empty($credentials['secret']) && ! empty($credentials['bucket']);

        return [
            'active' => Helpers::getDisk() === 's3' ? 's3' : 'local',
            'local' => $this->roundTrip(Storage::build(['throw' => true] + config('filesystems.disks.public')), false),
            's3' => $configured
                ? $this->roundTrip(Storage::build(['throw' => true] + config('filesystems.disks.s3')), true)
                : array_fill_keys(['write', 'read', 'public', 'delete'], $this->result('not_set')),
        ];
    }

    private function roundTrip(Filesystem $disk, bool $checkPublicUrl): array
    {
        $path = self::DIR . '/' . Str::uuid() . '.txt';
        $content = 'storage-check ' . now()->toIso8601String();
        $results = array_fill_keys($checkPublicUrl ? ['write', 'read', 'public', 'delete'] : ['write', 'read', 'delete'], $this->result('skipped'));

        try {
            $disk->put($path, $content);
            $results['write'] = $this->result('pass');
        } catch (Throwable $exception) {
            $results['write'] = $this->result('fail', $this->errorOf($exception));

            return $results;
        }

        try {
            $results['read'] = $disk->get($path) === $content
                ? $this->result('pass')
                : $this->result('fail', 'content_mismatch');
        } catch (Throwable $exception) {
            $results['read'] = $this->result('fail', $this->errorOf($exception));
        }

        if ($checkPublicUrl) {
            $results['public'] = $this->publicUrlResult($disk, $path, $content);
        }

        try {
            $disk->delete($path);
            $results['delete'] = $disk->exists($path) ? $this->result('fail', 'still_exists') : $this->result('pass');
        } catch (Throwable $exception) {
            $results['delete'] = $this->result('fail', $this->errorOf($exception));
        }

        rescue(fn () => $disk->allFiles(self::DIR) === [] && $disk->deleteDirectory(self::DIR), report: false);

        return $results;
    }

    private function publicUrlResult(Filesystem $disk, string $path, string $content): array
    {
        try {
            $url = $disk->url($path);
            $response = Http::timeout(10)->get($url);
        } catch (Throwable $exception) {
            return $this->result('fail', $this->errorOf($exception));
        }

        if ($response->successful() && $response->body() === $content) {
            return $this->result('pass');
        }

        return $this->result('fail', $response->status() === 403 ? 'not_public' : 'HTTP ' . $response->status());
    }

    private function errorOf(Throwable $exception): string
    {
        for ($cause = $exception; $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof AwsException) {
                return trim(($cause->getAwsErrorCode() ?? '') . ': ' . ($cause->getAwsErrorMessage() ?? $cause->getMessage()), ': ');
            }
        }

        return mb_strimwidth($exception->getPrevious()?->getMessage() ?: $exception->getMessage(), 0, 300, '…');
    }

    private function result(string $state, ?string $detail = null): array
    {
        return ['state' => $state, 'detail' => $detail];
    }
}
