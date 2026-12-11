<?php

namespace App\Services\Search;

use App\Models\RecentSearch;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Collection;

class RecentSearchService extends BaseService
{
    private const KEEP = 15;

    public function record(array $data): void
    {
        RecentSearch::create([
            'user_id' => $data['user_id'],
            'user_type' => 'App\\Models\\User',
            'keyword' => $data['keyword'],
            'route_name' => 'api.v1.items.search',
            'route_uri' => $data['route_uri'],
            'route_full_url' => $data['route_full_url'],
        ]);
    }

    public function recordClick(array $data): void
    {
        $existing = $this->userQuery($data['user_id'], $data['user_type'])
            ->where('route_uri', $data['route_uri'])
            ->first();

        if ($existing) {
            $existing->created_at = now();
            $existing->module_id = $data['module_id'];
            $existing->update();

            return;
        }

        $clicked = new RecentSearch();
        $clicked->user_id = $data['user_id'];
        $clicked->user_type = $data['user_type'];
        $clicked->route_name = $data['route_name'];
        $clicked->route_uri = $data['route_uri'];
        $clicked->module_id = $data['module_id'];
        $clicked->keyword = $data['keyword'];
        $clicked->route_full_url = $this->appendKeyword($data['route_full_url'], $data['keyword']);
        $clicked->save();

        $this->trim($data['user_id'], $data['user_type']);
    }

    public function listForPanelModule(int|string $userId, string $userType, mixed $moduleId): Collection
    {
        return $this->userQuery($userId, $userType)
            ->where(function ($query) use ($moduleId) {
                $query->whereNull('module_id')->orWhere('module_id', $moduleId);
            })
            ->orderBy('created_at', 'desc')
            ->get();
    }

    private function userQuery(int|string $userId, string $userType)
    {
        return RecentSearch::where('user_id', $userId)->where('user_type', $userType);
    }

    private function trim(int|string $userId, string $userType): void
    {
        $query = $this->userQuery($userId, $userType);

        if ($query->count() <= self::KEEP) {
            return;
        }

        $query->orderBy('created_at', 'asc')->first()?->delete();
    }

    private function appendKeyword(?string $url, ?string $keyword): ?string
    {
        if ($url === null || $keyword === null || trim($keyword) === '') {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . 'keyword=' . urlencode($keyword);
    }
}
