<?php

namespace Modules\AI\app\Agents\Tools;

use Modules\AI\app\Agents\AiResponseContext;
use Modules\Rental\Entities\VehicleCategory;
use Modules\Rental\Entities\Vehicle;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class GetRentalCategoriesTool implements Tool
{
    /**
     * @param int[] $zoneIds Overlapping zones the user falls inside.
     */
    public function __construct(
        private readonly AiResponseContext $context,
        private readonly ?int $moduleId = null,
        private readonly array $zoneIds = [],
    ) {}

    public function description(): string
    {
        return 'Get the rental platform\'s vehicle CATEGORIES with the number of active vehicles in each (e.g. Sedan — 12 vehicles). Use this when the user asks "what categories", "vehicle types", "show categories", or wants to browse by category. Read-only.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->number()->description('Number of categories to return, default 8, max 10')->required()->nullable(),
        ];
    }

    public function handle(Request $request): string
    {
        $args  = $request->all();
        $limit = min((int) ($args['limit'] ?? 8), 10);

        // Only vehicles a customer could book: an active provider's, in this module and serving the
        // customer's pickup zones when those are known.
        $vehicleCounts = Vehicle::active()
            ->whereNotNull('category_id')
            ->when($this->moduleId || $this->zoneIds, fn ($q) => $q->whereHas('provider', fn ($p) => $p
                ->when($this->moduleId, fn ($m) => $m->where('module_id', $this->moduleId))
                ->when($this->zoneIds, fn ($z) => $z->servingPickupZones($this->zoneIds))))
            ->selectRaw('category_id, COUNT(*) as vehicle_count, SUM(total_trip) as total_trips')
            ->groupBy('category_id')
            ->pluck('vehicle_count', 'category_id')
            ->all();

        $categories = VehicleCategory::ofStatus(1)
            ->when($vehicleCounts, fn ($q) => $q->whereIn('id', array_keys($vehicleCounts)), fn ($q) => $q->limit(50))
            ->get(['id', 'name'])
            ->map(function ($c) use ($vehicleCounts) {
                $c->vehicle_count = (int) ($vehicleCounts[$c->id] ?? 0);
                return $c;
            })
            ->sortByDesc('vehicle_count')
            ->take($limit)
            ->values();

        $this->context->recordTool('GetRentalCategoriesTool');

        if ($categories->isEmpty()) {
            return 'No vehicle categories available.';
        }

        $lines = $categories->map(function ($c): string {
            $count = (int) $c->vehicle_count;
            return $count > 0
                ? $c->name . ' (' . $count . ' vehicles)'
                : $c->name;
        })->all();

        return count($lines) . ' vehicle categories: ' . implode(', ', $lines);
    }
}
