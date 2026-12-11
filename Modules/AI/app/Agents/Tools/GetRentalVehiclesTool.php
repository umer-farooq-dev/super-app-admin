<?php

namespace Modules\AI\app\Agents\Tools;

use App\Services\System\DistanceService;
use Modules\AI\app\Agents\AiResponseContext;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Http\Resources\Concerns\PresentsVehiclePrices;
use Modules\Rental\Services\Vehicle\VehicleService;
use Modules\Rental\Support\RentalCustomerDocuments;
use Modules\Rental\Support\RentalTripTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class GetRentalVehiclesTool implements Tool
{
    use PresentsVehiclePrices;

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
        return 'Suggest rental vehicles the customer can book, with brand, rates per trip type (hourly, per day, monthly, one-way and round-way distance) for "with driver" and, when it can be booked, "self-drive", after discounts — plus rating and provider. Read-only — listings only, you cannot book through this tool. Use filters to narrow results when the user mentions a brand, category, price ceiling, trip type or who drives.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'keyword'      => $schema->string()->description('Optional name/brand keyword to match')->required()->nullable(),
            'brand_id'     => $schema->number()->description('Optional VehicleBrand id to filter by')->required()->nullable(),
            'category_id'  => $schema->number()->description('Optional VehicleCategory id to filter by')->required()->nullable(),
            'pricing_type' => $schema->string()->description('Trip type the user mentioned: "hourly", "day_wise" (per day), "monthly", "one_way" or "round_way" (per distance). "daily" and "distance" are accepted as day_wise and one_way.')->required()->nullable(),
            'driven_by'    => $schema->string()->description('"driver" for a vehicle with a driver, "self" for self-drive, or null for either')->required()->nullable(),
            'max_price'    => $schema->number()->description('Maximum rate the user is willing to pay, after discount (interpreted in the pricing_type unit)')->required()->nullable(),
            'sort'         => $schema->string()->description('Sort order: "rating" (default — best rated first), "trips" (most rented), "cheapest"')->required()->nullable(),
            'limit'        => $schema->number()->description('Number of vehicles to return, default 5, max 8')->required()->nullable(),
        ];
    }

    public function handle(Request $request): string
    {
        $args       = $request->all();
        $keyword    = trim((string) ($args['keyword'] ?? '')) ?: null;
        $brandId    = ($args['brand_id'] ?? null) ? (int) $args['brand_id'] : null;
        $categoryId = ($args['category_id'] ?? null) ? (int) $args['category_id'] : null;
        $maxPrice   = ($args['max_price'] ?? null) !== null ? (float) $args['max_price'] : null;
        $sort       = $args['sort'] ?? 'rating';
        $limit      = min((int) ($args['limit'] ?? 5), 8);

        $tripType = match ($args['pricing_type'] ?? null) {
            'hourly'              => RentalTripTypes::HOURLY,
            'daily', 'day_wise'   => RentalTripTypes::DAY_WISE,
            'monthly'             => RentalTripTypes::MONTHLY,
            'distance', 'one_way' => RentalTripTypes::ONE_WAY,
            'round_way'           => RentalTripTypes::ROUND_WAY,
            default               => null,
        };
        $drivenBy = in_array($args['driven_by'] ?? null, RentalTripTypes::FLOWS, true) ? $args['driven_by'] : null;

        // The customer app's own search: only vehicles a customer could book, priced and filtered
        // on vehicle_prices after the flow's discount, with the provider's pickup zones matched.
        $query = app(VehicleService::class)->customerSearchQuery([
            'name'         => $keyword,
            'brand_ids'    => $brandId ? [$brandId] : null,
            'category_ids' => $categoryId ? [$categoryId] : null,
            'driven_by'    => $drivenBy ?? VehicleService::ANY,
            'trip_type'    => $tripType,
            'max_price'    => $maxPrice,
            'pickup_zones' => array_values($this->zoneIds),
            'sortby_price' => $sort === 'cheapest' ? 'asc' : null,
            'top_rated'    => ! in_array($sort, ['cheapest', 'trips'], true) ? 1 : null,
        ]);

        if ($sort === 'trips') {
            $query->reorder()->orderByDesc('total_trip')->orderByDesc('avg_rating')->orderByDesc('vehicles.id');
        }

        $vehicles = $query
            ->with(['brand:id,name', 'category:id,name', 'provider:id,name', 'provider.storeConfig', 'prices'])
            ->limit($limit)
            ->get();

        $this->context->recordTool('GetRentalVehiclesTool');

        $selfBookable = RentalTripTypes::selfDrivenBookable();

        if ($vehicles->isEmpty()) {
            return 'No rental vehicles match those criteria.' . ($selfBookable ? '' : ' Self-drive is not bookable right now.');
        }

        $showsSelf = false;

        $lines = $vehicles->map(function (Vehicle $v) use ($drivenBy, $selfBookable, &$showsSelf): string {
            $brand    = $v->brand?->name;
            $name     = trim(($brand ? $brand . ' ' : '') . $v->getAttribute('name'));
            $rating   = (float) $v->getAttribute('avg_rating');
            $trips    = (int) $v->getAttribute('total_trip');
            $category = $v->category?->name;
            $provider = $v->provider?->getAttribute('name');

            $block  = $this->pricingBlock($v, offeredOnly: true);
            $prices = [];
            foreach (($block['pricing'] ?? []) as $flow => $info) {
                if (($drivenBy && $flow !== $drivenBy) || empty($info['types'])) {
                    continue;
                }
                if ($flow === RentalTripTypes::SELF && ! $selfBookable) {
                    continue;
                }

                $rates = array_map(function (array $type): string {
                    $rate = $this->amount($type['discounted_price']) . $this->unit($type['trip_type']);
                    if ($type['discounted_price'] < $type['price']) {
                        $rate .= ' (was ' . $this->amount($type['price']) . ')';
                    }
                    return $rate;
                }, $info['types']);

                $text = ($flow === RentalTripTypes::SELF ? 'self-drive: ' : 'with driver: ') . implode(', ', $rates);
                if ($info['trip_discount'] > 0) {
                    $text .= ', save ' . $this->amount($info['trip_discount']) . ' per trip';
                }
                if ($flow === RentalTripTypes::SELF) {
                    $showsSelf = true;
                    $charges   = $block['other_charges'] ?? [];
                    if (($charges['security_deposit_status'] ?? 0) && ($charges['security_deposit'] ?? 0) > 0) {
                        $text .= ', security deposit ' . $this->amount($charges['security_deposit']) . ' paid online';
                    }
                }
                $prices[] = $text;
            }

            $parts = [$name];
            if ($category) {
                $parts[] = '(' . $category . ')';
            }
            if (!empty($prices)) {
                $parts[] = implode('; ', $prices);
            }
            if ($rating > 0) {
                $parts[] = '★' . number_format($rating, 1) . ($trips > 0 ? ' (' . $trips . ' trips)' : '');
            } elseif ($trips > 0) {
                $parts[] = $trips . ' trips';
            }
            if ($provider) {
                $parts[] = 'by ' . $provider;
            }

            return implode(' — ', $parts);
        })->all();

        $notes = [];
        if ($showsSelf && ($documents = $this->selfDriveDocuments()) !== '') {
            $notes[] = 'Self-drive bookings need these documents on file: ' . $documents . '.';
        }
        if (! $selfBookable) {
            $notes[] = 'Self-drive is not bookable right now.';
        }

        return count($lines) . ' vehicles: ' . implode(' | ', $lines) . ($notes ? ' ' . implode(' ', $notes) : '');
    }

    /** The documents the admin asks of a self-drive customer, as one phrase. */
    private function selfDriveDocuments(): string
    {
        $settings  = RentalCustomerDocuments::settings();
        $documents = [];

        if ($settings['driving_license']) {
            $documents[] = RentalCustomerDocuments::label(RentalCustomerDocuments::DRIVING_LICENSE);
        }
        if ($settings['identity']['status'] && $settings['identity']['types']) {
            $documents[] = implode(' or ', array_map(
                fn (string $type) => RentalCustomerDocuments::label($type),
                $settings['identity']['types']
            ));
        }

        return implode('; ', $documents);
    }

    private function unit(string $tripType): string
    {
        return match ($tripType) {
            RentalTripTypes::HOURLY    => '/hr',
            RentalTripTypes::DAY_WISE  => '/day',
            RentalTripTypes::MONTHLY   => '/month',
            RentalTripTypes::ONE_WAY   => '/' . app(DistanceService::class)->unitLabel() . ' one-way',
            RentalTripTypes::ROUND_WAY => '/' . app(DistanceService::class)->unitLabel() . ' round-way',
            default                    => '',
        };
    }

    private function amount(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
