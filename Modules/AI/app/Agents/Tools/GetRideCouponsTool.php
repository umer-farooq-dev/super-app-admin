<?php

namespace Modules\AI\app\Agents\Tools;

use Modules\AI\app\Agents\AiResponseContext;
use Modules\RideShare\Entities\RideCoupon;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class GetRideCouponsTool implements Tool
{
    /**
     * @param int[] $zoneIds Overlapping zones the customer falls inside.
     */
    public function __construct(
        private readonly AiResponseContext $context,
        private readonly ?User             $user    = null,
        private readonly array             $zoneIds = [],
    ) {}

    public function description(): string
    {
        return 'List the ride-share coupons currently applicable to the customer in their area. Use for "any ride coupons?", "ride discounts", "promo for cabs". Returns coupon code, discount, min trip amount, and expiry. Read-only — does not apply the coupon (apply happens at booking).';
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): string
    {
        $this->context->recordTool('GetRideCouponsTool');

        $today = date('Y-m-d');

        $query = RideCoupon::query()
            ->where('status', 1)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('expire_date', '>=', $today);

        if (!empty($this->zoneIds)) {
            $zoneIds = $this->zoneIds;
            $query->where(fn ($q) => $q->whereDoesntHave('zones')
                ->orWhereHas('zones', fn ($z) => $z->whereIn('zones.id', $zoneIds)));
        } else {
            $query->whereDoesntHave('zones');
        }

        if ($this->user) {
            $userId = $this->user->getKey();
            $query->where(fn ($q) => $q->whereDoesntHave('customers')
                ->orWhereHas('customers', fn ($c) => $c->where('users.id', $userId)));
        } else {
            $query->whereDoesntHave('customers');
        }

        $coupons = $query
            ->orderBy('expire_date')
            ->limit(8)
            ->get([
                'id', 'code', 'title', 'discount', 'discount_type',
                'max_discount', 'min_purchase', 'expire_date', 'module_id',
            ]);

        if ($coupons->isEmpty()) {
            return 'No ride coupons are active for your area right now. Check back later or watch the app for new promotions.';
        }

        $lines = $coupons->map(function (RideCoupon $c) {
            $code      = $c->getAttribute('code') ?: ('#' . $c->getKey());
            $amount    = (float) $c->getAttribute('discount');
            $type      = (string) $c->getAttribute('discount_type');
            $discount  = $type === 'percentage'
                ? round($amount) . '% off'
                : 'flat ' . round($amount, 2) . ' off';
            $cap       = (float) $c->getAttribute('max_discount');
            $capPart   = ($type === 'percentage' && $cap > 0)
                ? ', max ' . round($cap, 2)
                : '';
            $minTrip   = (float) $c->getAttribute('min_purchase');
            $minPart   = $minTrip > 0
                ? ', min trip ' . round($minTrip, 2)
                : '';
            $expires   = $c->getAttribute('expire_date');
            $expiresAt = $expires
                ? ' (expires ' . (is_string($expires) ? $expires : $expires->format('Y-m-d')) . ')'
                : '';
            $name      = $c->getAttribute('title');
            $namePart  = $name ? ' — ' . $name : '';
            return '• ' . $code . ': ' . $discount . $capPart . $minPart . $expiresAt . $namePart;
        })->implode(PHP_EOL);

        return 'Active ride coupons for your area:' . PHP_EOL
            . $lines . PHP_EOL
            . 'Apply the code at booking time.';
    }
}
