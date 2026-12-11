<?php

namespace Modules\Rental\Console;

use App\Models\Store;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\RentalCustomerDocument;
use Modules\Rental\Entities\TripDepositLedger;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Support\RentalTripTypes;

/**
 * Dev only: fills the panels with demo rental trips of every kind — driver driven and self
 * driven, every trip type, every status, scheduled and instant, guests and customers, extra time /
 * fuel / toll on completed trips, security deposits on self-driven ones, and trip transactions for
 * completed paid trips so dashboards and reports have numbers. Dates spread over the last 12 months.
 *
 * Every demo trip carries DEMO_NOTE in trip_note; --remove deletes them and everything they made.
 * Transactions are inserted directly (wallets are not touched), so removal leaves no trace.
 */
class SeedDemoTrips extends Command
{
    public const DEMO_NOTE = 'Demo trip (rental:demo-trips)';

    private const DEMO_DOC_PREFIX = 'DEMO-';

    protected $signature = 'rental:demo-trips
        {--count=150 : How many trips to create}
        {--provider= : Only this provider (store id)}
        {--remove : Delete every demo trip instead}';

    protected $description = 'Dev only: seed (or --remove) demo rental trips of every type and status';

    /** Fallback unit prices when a vehicle has no price row for the flow and type. */
    private const DEFAULT_PRICES = [
        RentalTripTypes::HOURLY => 15, RentalTripTypes::DAY_WISE => 90, RentalTripTypes::MONTHLY => 1500,
        RentalTripTypes::ONE_WAY => 1.2, RentalTripTypes::ROUND_WAY => 1.0,
    ];

    /** Status mix: completed heavy, as on a live platform. */
    private const STATUSES = [
        'completed' => 45, 'pending' => 15, 'confirmed' => 12, 'ongoing' => 12, 'canceled' => 16,
    ];

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->confirm('This is production. Continue?')) {
            return self::FAILURE;
        }

        return $this->option('remove') ? $this->remove() : $this->seed();
    }

    private function seed(): int
    {
        $providers = Store::query()
            ->whereHas('module', fn ($q) => $q->where('module_type', 'rental'))
            ->when($this->option('provider'), fn ($q, $id) => $q->where('id', $id))
            ->get();

        $vehicles = Vehicle::whereIn('provider_id', $providers->pluck('id'))->get()->groupBy('provider_id');
        $providers = $providers->filter(fn ($p) => $vehicles->has($p->id))->values();

        if ($providers->isEmpty()) {
            $this->error('No rental provider with vehicles found. Add a provider and a vehicle first.');

            return self::FAILURE;
        }

        $prices = DB::table('vehicle_prices')->whereIn('vehicle_id', $vehicles->flatten()->pluck('id'))->where('status', 1)
            ->get()->groupBy(fn ($row) => "{$row->vehicle_id}:{$row->driven_by}:{$row->trip_type}");
        $identities = DB::table('vehicle_identities')->whereIn('vehicle_id', $vehicles->flatten()->pluck('id'))->get()->groupBy('vehicle_id');
        $drivers = DB::table('vehicle_drivers')->whereIn('provider_id', $providers->pluck('id'))->get()->groupBy('provider_id');
        $customers = User::query()->inRandomOrder()->limit(25)->get();

        $count = max(1, (int) $this->option('count'));
        $made = ['driver' => 0, 'self' => 0];

        $bar = $this->output->createProgressBar($count);
        DB::transaction(function () use ($count, $providers, $vehicles, $prices, $identities, $drivers, $customers, &$made, $bar) {
            for ($i = 0; $i < $count; $i++) {
                $provider = $providers->random();
                $flow = $i % 3 === 2 ? RentalTripTypes::SELF : RentalTripTypes::DRIVER; // about 1 in 3 self driven
                $customer = $customers->isNotEmpty() && ($flow === RentalTripTypes::SELF || random_int(1, 10) > 3) ? $customers->random() : null;

                $this->makeTrip($provider, $vehicles[$provider->id]->random(), $flow, $customer, $prices, $identities, $drivers->get($provider->id));
                $made[$flow]++;
                $bar->advance();
            }
        });
        $bar->finish();
        $this->newLine();

        $this->info("Created {$made['driver']} driver driven and {$made['self']} self driven demo trips across {$providers->count()} provider(s).");
        $this->line('Remove them with: php artisan rental:demo-trips --remove');

        return self::SUCCESS;
    }

    private function makeTrip(Store $provider, Vehicle $vehicle, string $flow, ?User $customer, $prices, $identities, $drivers): void
    {
        $types = $flow === RentalTripTypes::SELF ? RentalTripTypes::SELF_TYPES : RentalTripTypes::DRIVER_TYPES;
        $type = $types[array_rand($types)];
        $status = $this->pick(self::STATUSES);
        $scheduled = random_int(0, 1);

        // Created over the last 12 months, weighted to recent; open trips are recent.
        $createdAt = in_array($status, ['pending', 'confirmed', 'ongoing'], true)
            ? now()->subDays(random_int(0, 6))->subMinutes(random_int(0, 1440))
            : now()->subDays((int) floor(365 * (random_int(0, 1000) / 1000) ** 1.6))->subMinutes(random_int(0, 1440));
        $start = (clone $createdAt)->addMinutes($scheduled ? random_int(600, 4320) : random_int(10, 60));

        // Measure and fare.
        $quantity = random_int(1, 10) > 8 ? 2 : 1;
        $unit = (float) ($prices->get("{$vehicle->id}:{$flow}:{$type}")?->first()->price ?? self::DEFAULT_PRICES[$type]);
        $duration = null;
        $distance = 0;
        $hours = 0;
        $stayDays = 0;
        $returnAt = null;
        switch ($type) {
            case RentalTripTypes::HOURLY:
                $duration = random_int(2, 10);
                $hours = $duration;
                $units = $duration;
                $end = (clone $start)->addHours($duration);
                break;
            case RentalTripTypes::DAY_WISE:
                $duration = random_int(1, 6);
                $hours = $duration * 24;
                $units = $duration;
                $end = (clone $start)->addDays($duration);
                break;
            case RentalTripTypes::MONTHLY:
                $duration = random_int(1, 2);
                $hours = $duration * 720;
                $units = $duration;
                $end = (clone $start)->addMonths($duration);
                break;
            case RentalTripTypes::ONE_WAY:
                $distance = random_int(8, 90);
                $units = $distance;
                $hours = round($distance / 40, 2);
                $end = (clone $start)->addMinutes((int) ($hours * 60) + 15);
                break;
            default: // round way: both-ways distance, sometimes a stay
                $distance = random_int(10, 60) * 2;
                $stayDays = random_int(0, 2);
                $units = $distance;
                $hours = round($distance / 40, 2);
                $returnAt = (clone $start)->addDays($stayDays)->addHours(6);
                $end = (clone $returnAt)->addMinutes((int) ($hours * 30));
        }
        $stayCharge = $stayDays * (float) ($vehicle->round_way_stay_charge ?: 20);
        $fare = round($unit * $units * $quantity + $stayCharge * $quantity, 2);
        $discount = random_int(1, 10) > 8 ? round($fare * 0.1, 2) : 0;
        $tax = round(($fare - $discount) * 0.05, 2);

        // Completion extras on some completed trips.
        $completed = $status === 'completed';
        $lateMinutes = $completed && random_int(1, 10) > 6 ? random_int(20, 180) : 0;
        $extraTime = $lateMinutes ? round(ceil($lateMinutes / 60) * 10, 2) : 0;
        $extraTax = round($extraTime * 0.05, 2);
        $fuel = $completed && random_int(1, 10) > 7 ? random_int(10, 40) : 0;
        $toll = $completed && $flow === RentalTripTypes::DRIVER && random_int(1, 10) > 7 ? random_int(3, 15) : 0;
        $total = round($fare - $discount + $tax + $extraTime + $extraTax + $fuel + $toll, 2);

        // Deposit on self-driven trips.
        $deposit = $flow === RentalTripTypes::SELF ? 100.0 * $quantity : 0;
        // Held until claimed; a completed (paid) or cancelled trip's deposit may be claimed, then approved.
        $over = $status === 'completed' || $status === 'canceled';
        $depositStatus = match (true) {
            ! $deposit => 'none',
            $status === 'pending' => random_int(0, 1) ? 'paid' : 'unpaid',
            $status === 'canceled' && random_int(0, 2) === 0 => 'unpaid',
            ! $over || ! $customer => 'paid',
            default => ['paid', 'claimed', 'settled', 'settled'][random_int(0, 3)],
        };
        $claimed = in_array($depositStatus, ['claimed', 'settled'], true);
        $claimMethod = $claimed ? (random_int(0, 1) ? 'wallet' : 'offline') : null;
        $deduction = $depositStatus === 'settled' && random_int(1, 10) > 7 ? 20.0 : 0.0;

        $paymentMethod = ['cash_payment', 'cash_payment', 'wallet', 'digital_payment'][array_rand([0, 1, 2, 3])];
        $location = fn ($name, $dLat, $dLng) => json_encode([
            'location_name' => $name,
            'lat' => (string) round((float) ($provider->latitude ?: 23.8103) + $dLat, 6),
            'lng' => (string) round((float) ($provider->longitude ?: 90.4125) + $dLng, 6),
        ]);
        $pickup = $flow === RentalTripTypes::SELF
            ? $location($provider->address ?: $provider->name, 0, 0)
            : $location('Demo pickup '.random_int(1, 99), random_int(-50, 50) / 1000, random_int(-50, 50) / 1000);
        $destination = $location('Demo destination '.random_int(1, 99), random_int(-200, 200) / 1000, random_int(-200, 200) / 1000);

        $stamps = $this->statusStamps($status, $createdAt, $start, $end);
        $overAt = $stamps['completed'] ?? $stamps['canceled'] ?? null;
        $claimedAt = $claimed ? (clone $overAt)->addHours(random_int(1, 48)) : null;
        $approvedAt = $depositStatus === 'settled' ? (clone $claimedAt)->addHours(random_int(1, 24)) : null;
        $canceledBy = $status === 'canceled' ? ['user', 'vendor', 'admin'][random_int(0, 2)] : 'none';

        $tripId = DB::table('trips')->insertGetId([
            'user_id' => $customer?->id ?? random_int(900000, 999999),
            'is_guest' => $customer ? 0 : 1,
            'provider_id' => $provider->id,
            'zone_id' => $provider->zone_id,
            'module_id' => $provider->module_id,
            'trip_amount' => $total,
            'discount_on_trip' => $discount,
            'discount_on_trip_by' => $discount ? 'vendor' : 'none',
            'coupon_discount_amount' => 0,
            'coupon_discount_by' => 'none',
            'trip_status' => $status,
            'payment_status' => $completed ? 'paid' : 'unpaid',
            'payment_method' => $paymentMethod,
            'tax_amount' => $tax + $extraTax,
            'tax_status' => 'excluded',
            'tax_percentage' => 5,
            'trip_type' => $type,
            'driven_by' => $flow,
            'additional_charge' => 0,
            'partially_paid_amount' => 0,
            'distance' => $distance,
            'estimated_hours' => $hours,
            'duration' => $duration,
            'stay_days' => $stayDays,
            'return_at' => $returnAt,
            'ref_bonus_amount' => 0,
            'canceled_by' => $canceledBy,
            'cancellation_reason' => $status === 'canceled' ? ['Change of plans', 'Found another ride', 'Vehicle not available', 'Documents unclear'][random_int(0, 3)] : null,
            'pickup_location' => $pickup,
            'destination_location' => $destination,
            'user_info' => json_encode([
                'contact_person_name' => $customer?->f_name ? trim($customer->f_name.' '.$customer->l_name) : 'Guest '.random_int(100, 999),
                'contact_person_number' => $customer?->phone ?? '+8801'.random_int(300000000, 999999999),
                'contact_person_email' => $customer?->email ?? 'guest'.random_int(100, 999).'@example.com',
            ]),
            'trip_note' => self::DEMO_NOTE,
            'otp' => (string) random_int(1000, 9999),
            'scheduled' => $scheduled,
            'schedule_at' => $start,
            'quantity' => $quantity,
            'estimated_trip_end_time' => $end,
            'returned_at' => $completed ? (clone $end)->addMinutes($lateMinutes) : null,
            'extra_time_minutes' => $lateMinutes,
            'extra_time_charge' => $extraTime,
            'extra_time_tax' => $extraTax,
            'fuel_cost' => $fuel,
            'toll_cost' => $toll,
            'pass_through_amount' => $fuel + $toll,
            'settlement_note' => $fuel || $toll ? 'Demo: fuel / toll at return' : null,
            'settled_at' => $completed ? $stamps['completed'] : null,
            'created_at' => $createdAt,
            'updated_at' => $stamps['completed'] ?? $stamps['canceled'] ?? $createdAt,
        ] + $stamps);

        $detailId = DB::table('trip_details')->insertGetId([
            'trip_id' => $tripId,
            'vehicle_id' => $vehicle->id,
            'quantity' => $quantity,
            'price' => round($fare / $quantity, 2),
            'original_price' => round($fare / $quantity, 2),
            'calculated_price' => $fare,
            'discount_on_trip' => $discount,
            'tax_amount' => $tax,
            'tax_status' => 'excluded',
            'tax_percentage' => 5,
            'discount_type' => $discount ? 'percent' : null,
            'discount_on_trip_by' => $discount ? 'vendor' : 'none',
            'discount_percentage' => $discount ? 10 : 0,
            // Attributes only: withoutRelations() drops the translations the name accessor reads.
            'vehicle_details' => json_encode($vehicle->attributesToArray()),
            'rental_type' => $type,
            'driven_by' => $flow,
            'duration' => $duration,
            'return_at' => $returnAt,
            'stay_days' => $stayDays,
            'stay_charge' => $stayCharge,
            'estimated_hours' => $hours,
            'distance' => $distance,
            'scheduled' => $scheduled,
            'schedule_at' => $start,
            'estimated_trip_end_time' => $end,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        // Assigned vehicle (and driver for driver driven) once confirmed.
        if (in_array($status, ['confirmed', 'ongoing', 'completed'], true)) {
            $identity = $identities->get($vehicle->id)?->random();
            $driver = $flow === RentalTripTypes::DRIVER ? $drivers?->random() : null;
            if ($identity || $driver) {
                DB::table('trip_vehicle_details')->insert([
                    'trip_id' => $tripId, 'vehicle_id' => $vehicle->id, 'trip_details_id' => $detailId,
                    'vehicle_identity_id' => $identity?->id, 'vehicle_driver_id' => $driver?->id,
                    'estimated_trip_end_time' => $end, 'is_completed' => $completed ? 1 : 0,
                    'created_at' => $stamps['confirmed'], 'updated_at' => $stamps['confirmed'],
                ]);
            }
        }

        if ($deposit) {
            $paid = $depositStatus !== 'unpaid';
            DB::table('trip_deposits')->insert([
                'trip_id' => $tripId, 'user_id' => $customer?->id, 'provider_id' => $provider->id,
                'amount' => $deposit, 'status' => $depositStatus,
                'payment_method' => $paid ? (random_int(0, 1) ? 'wallet' : 'digital_payment') : null,
                'paid_at' => $paid ? (clone $createdAt)->addMinutes(5) : null,
                'claim_method' => $claimMethod,
                'claim_info' => $claimMethod === 'offline' ? json_encode(['method_id' => null, 'method_name' => 'Bkash', 'account_holder_name' => 'Demo Customer', 'phone_number' => '+8801700000000']) : null,
                'claimed_at' => $claimedAt,
                'refunded_amount' => $depositStatus === 'settled' ? $deposit - $deduction : 0,
                'deduction_amount' => $deduction,
                'deduction_reason' => $deduction ? 'Demo: the side mirror was damaged' : null,
                'approved_by' => $approvedAt ? 'admin' : null,
                'settled_at' => $approvedAt,
                'created_at' => $createdAt, 'updated_at' => $approvedAt ?? $claimedAt ?? $createdAt,
            ]);
        }
        $this->depositLedger($tripId, $deposit, $depositStatus, $createdAt, $claimMethod, $claimedAt, $approvedAt, $deduction);

        if ($flow === RentalTripTypes::SELF && $customer) {
            $this->documents($tripId, $customer, $status, $createdAt);
        }

        if ($completed) {
            $this->transaction($tripId, $provider, $flow, $total, $tax + $extraTax, $discount, $extraTime, $fuel + $toll, $stamps['completed']);
        }
    }

    /** Status timestamps up to the trip's status. */
    private function statusStamps(string $status, Carbon $createdAt, Carbon $start, Carbon $end): array
    {
        $stamps = ['pending' => $createdAt, 'confirmed' => null, 'ongoing' => null, 'completed' => null, 'canceled' => null];
        $reached = ['pending' => 0, 'confirmed' => 1, 'ongoing' => 2, 'completed' => 3][$status] ?? 0;

        if ($status === 'canceled') {
            $stamps['canceled'] = (clone $createdAt)->addMinutes(random_int(5, 600));

            return $stamps;
        }
        if ($reached >= 1) {
            $stamps['confirmed'] = (clone $createdAt)->addMinutes(random_int(2, 60));
        }
        if ($reached >= 2) {
            $stamps['ongoing'] = $start->isFuture() ? (clone $stamps['confirmed'])->addMinutes(5) : clone $start;
        }
        if ($reached >= 3) {
            $stamps['completed'] = $end->isFuture() ? now() : clone $end;
        }

        return $stamps;
    }

    private function depositLedger(int $tripId, float $deposit, string $status, Carbon $createdAt, ?string $claimMethod, ?Carbon $claimedAt, ?Carbon $approvedAt, float $deduction): void
    {
        if (! $deposit || $status === 'unpaid' || $status === 'none') {
            return;
        }

        $rows = [[TripDepositLedger::PAID, $deposit, 'wallet', null, (clone $createdAt)->addMinutes(5)]];
        if ($claimedAt) {
            $rows[] = [TripDepositLedger::CLAIMED, $deposit, $claimMethod, null, $claimedAt];
        }
        if ($approvedAt) {
            $rows[] = [TripDepositLedger::REFUNDED, $deposit - $deduction, $claimMethod, null, $approvedAt];
            if ($deduction) {
                $rows[] = [TripDepositLedger::DEDUCTED, $deduction, null, 'Demo: the side mirror was damaged', $approvedAt];
            }
        }

        foreach ($rows as [$type, $amount, $method, $note, $at]) {
            DB::table('trip_deposit_ledger')->insert([
                'trip_id' => $tripId, 'type' => $type, 'amount' => $amount, 'method' => $method,
                'note' => $note ?? 'Demo', 'created_by' => $type === TripDepositLedger::REFUNDED || $type === TripDepositLedger::DEDUCTED ? 'admin' : 'customer',
                'created_by_id' => null, 'created_at' => $at, 'updated_at' => $at,
            ]);
        }
    }

    /** A driving licence and a national ID for self-driven customers who have none; kept on the trip. */
    private function documents(int $tripId, User $customer, string $status, Carbon $createdAt): void
    {
        foreach (['driving_license', 'national_id'] as $type) {
            if (! DB::table('rental_customer_documents')->where(['user_id' => $customer->id, 'type' => $type])->exists()) {
                DB::table('rental_customer_documents')->insert([
                    'user_id' => $customer->id, 'type' => $type, 'number' => self::DEMO_DOC_PREFIX.strtoupper(substr($type, 0, 2)).'-'.random_int(100000, 999999),
                    'expiry_date' => now()->addYears(2)->toDateString(), 'images' => json_encode([['name' => 'demo-front.png', 'type' => 'image'], ['name' => 'demo-back.png', 'type' => 'image']]),
                    'storage' => 'public', 'status' => RentalCustomerDocument::PENDING,
                    'created_at' => $createdAt, 'updated_at' => $createdAt,
                ]);
            }
        }

        $documents = DB::table('rental_customer_documents')->where('user_id', $customer->id)->whereIn('type', ['driving_license', 'national_id']);
        if (in_array($status, ['confirmed', 'ongoing', 'completed'], true)) {
            (clone $documents)->where('number', 'like', self::DEMO_DOC_PREFIX.'%')
                ->update(['status' => RentalCustomerDocument::APPROVED, 'approved_by' => 'vendor', 'approved_at' => $createdAt]);
        }
        DB::table('trips')->where('id', $tripId)->update(['customer_document_ids' => json_encode((clone $documents)->pluck('id')->all())]);
    }

    /** Same figures create_transaction() writes, without touching wallets. */
    private function transaction(int $tripId, Store $provider, string $flow, float $total, float $tax, float $discount, float $extraTime, float $passThrough, Carbon $at): void
    {
        $subscribed = $provider->store_business_model === 'subscription';
        $rate = $subscribed ? 0 : (float) ($provider->comission ?? \App\CentralLogics\Helpers::get_business_settings('admin_commission', false) ?? 0);
        $base = $total - $tax + $discount - $passThrough;
        $commission = round($base * $rate / 100, 2);
        $storeAmount = round($base + $tax - $commission - $discount + $passThrough, 2);

        DB::table('trip_transactions')->insert([
            'vendor_id' => $provider->vendor_id, 'provider_id' => $provider->id, 'trip_id' => $tripId,
            'driven_by' => $flow, 'extra_time_amount' => $extraTime, 'pass_through_amount' => $passThrough,
            'trip_amount' => $total, 'store_amount' => $storeAmount, 'admin_commission' => $commission,
            'admin_expense' => 0, 'pro_discount' => 0, 'tax' => $tax, 'received_by' => 'vendor',
            'zone_id' => $provider->zone_id, 'module_id' => $provider->module_id,
            'store_expense' => $discount, 'discount_amount_by_store' => $discount, 'status' => null,
            'additional_charge' => 0, 'ref_bonus_amount' => 0, 'is_subscribed' => $subscribed ? 1 : 0,
            'commission_percentage' => $rate, 'admin_net_income' => $commission,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function pick(array $weights): string
    {
        $roll = random_int(1, array_sum($weights));
        foreach ($weights as $value => $weight) {
            if (($roll -= $weight) <= 0) {
                return $value;
            }
        }

        return array_key_first($weights);
    }

    private function remove(): int
    {
        $ids = DB::table('trips')->where('trip_note', self::DEMO_NOTE)->pluck('id');

        DB::transaction(function () use ($ids) {
            foreach ($ids->chunk(500) as $chunk) {
                DB::table('trip_transactions')->whereIn('trip_id', $chunk)->delete();
                DB::table('trip_deposit_ledger')->whereIn('trip_id', $chunk)->delete();
                DB::table('trip_deposits')->whereIn('trip_id', $chunk)->delete();
                DB::table('trip_vehicle_details')->whereIn('trip_id', $chunk)->delete();
                DB::table('trip_details')->whereIn('trip_id', $chunk)->delete();
                DB::table('trips')->whereIn('id', $chunk)->delete();
            }
            DB::table('rental_customer_documents')->where('number', 'like', self::DEMO_DOC_PREFIX.'%')->delete();
        });

        $this->info("Removed {$ids->count()} demo trips and the demo customer documents.");

        return self::SUCCESS;
    }
}
