<?php

namespace Database\Seeders;

use App\Models\BusinessSetting;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use MatanYadaev\EloquentSpatial\Objects\LineString;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Objects\Polygon;
use Modules\Classifieds\Entities\ClassifiedAttribute;
use Modules\Classifieds\Entities\ClassifiedCategory;
use Modules\Classifieds\Entities\ClassifiedListing;
use Modules\Escrow\Entities\IntercityHub;
use Modules\Monetization\Entities\BoostPackage;
use Modules\Monetization\Entities\SponsoredVideoAd;
use Modules\ReelsModule\Entities\LiveStream;
use Modules\ReelsModule\Entities\Reel;
use Modules\VoicePack\Entities\VoicePack;

class SuperAppDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedBusinessSettings();
        $this->seedZonesAndModules();
        $user = $this->seedDemoUserAndStore();
        $this->seedClassifieds($user->id);
        $this->seedReelsAndLive($user->id);
        $this->seedVoicePacks();
        $this->seedMonetization($user->id);
        $this->seedEscrowHubs();

        Cache::flush();
    }

    private function seedBusinessSettings(): void
    {
        $settings = [
            'country' => 'BF',
            'currency' => 'XOF',
            'currency_symbol_position' => 'right',
            'timezone' => 'Africa/Ouagadougou',
            'social_login' => json_encode([
                ['login_medium' => 'google', 'client_id' => null, 'client_secret' => null, 'status' => '0'],
                ['login_medium' => 'facebook', 'client_id' => null, 'client_secret' => null, 'status' => '0'],
            ]),
            'apple_login' => json_encode([
                ['login_medium' => 'apple', 'client_id' => '', 'client_secret' => '', 'team_id' => '', 'key_id' => '', 'service_file' => '', 'redirect_url' => '', 'status' => '0'],
            ]),
            'superapp_features' => json_encode([
                'voice_packs_enabled' => 1,
                'classifieds_enabled' => 1,
                'classifieds_auto_approve' => 1,
                'live_selling_enabled' => 1,
                'reels_low_data_mode' => 1,
                'chat_quick_offer_enabled' => 1,
                'escrow_enabled' => 1,
            ]),
        ];

        foreach ($settings as $key => $value) {
            BusinessSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    private function seedZonesAndModules(): void
    {
        $ouagaPoly = new Polygon([
            new LineString([
                new Point(12.2500, -1.6500),
                new Point(12.5000, -1.6500),
                new Point(12.5000, -1.3800),
                new Point(12.2500, -1.3800),
                new Point(12.2500, -1.6500),
            ]),
        ]);

        $boboPoly = new Polygon([
            new LineString([
                new Point(11.0800, -4.3800),
                new Point(11.2700, -4.3800),
                new Point(11.2700, -4.2000),
                new Point(11.0800, -4.2000),
                new Point(11.0800, -4.3800),
            ]),
        ]);

        $ouaga = Zone::find(1);
        if ($ouaga) {
            $ouaga->name = 'Ouagadougou';
            $ouaga->display_name = 'Ouagadougou';
            $ouaga->coordinates = $ouagaPoly;
            $ouaga->status = 1;
            $ouaga->is_default = 1;
            $ouaga->cash_on_delivery = 1;
            $ouaga->digital_payment = 1;
            $ouaga->offline_payment = 1;
            $ouaga->save();
        } else {
            $ouaga = Zone::create([
                'name' => 'Ouagadougou',
                'display_name' => 'Ouagadougou',
                'coordinates' => $ouagaPoly,
                'status' => 1,
                'is_default' => 1,
                'cash_on_delivery' => 1,
                'digital_payment' => 1,
                'offline_payment' => 1,
            ]);
        }

        $bobo = Zone::firstOrNew(['name' => 'Bobo-Dioulasso']);
        $bobo->display_name = 'Bobo-Dioulasso';
        $bobo->coordinates = $boboPoly;
        $bobo->status = 1;
        $bobo->cash_on_delivery = 1;
        $bobo->digital_payment = 1;
        $bobo->offline_payment = 1;
        $bobo->save();

        foreach ([$ouaga->id, $bobo->id] as $zoneId) {
            DB::table('module_zone')->updateOrInsert(
                ['module_id' => 1, 'zone_id' => $zoneId],
                [
                    'per_km_shipping_charge' => 250,
                    'minimum_shipping_charge' => 500,
                    'maximum_shipping_charge' => 3000,
                    'maximum_cod_order_amount' => 100000,
                    'minimum_delivery_time' => 20,
                    'minimum_delivery_charge' => 500,
                ]
            );

            $rule = DB::table('delivery_rules')->where('zone_id', $zoneId)->first();
            $ruleId = $rule ? $rule->id : DB::table('delivery_rules')->insertGetId([
                'zone_id' => $zoneId,
                'module_id' => 1,
                'name' => 'Standard Burkina Delivery',
                'minimum_delivery_charge' => 500,
                'pricing_method' => 'fixed_amount',
                'per_km_charge' => 250,
                'maximum_delivery_charge' => 3000,
                'fixed_charge' => 500,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($rule) {
                DB::table('delivery_rules')->where('id', $ruleId)->update(['status' => 1]);
            }
            DB::table('delivery_rule_module')->updateOrInsert(
                ['delivery_rule_id' => $ruleId, 'module_id' => 1],
                ['created_at' => now(), 'updated_at' => now()]
            );

            $eta = DB::table('eta_configurations')->where('zone_id', $zoneId)->first();
            $etaId = $eta ? $eta->id : DB::table('eta_configurations')->insertGetId([
                'name' => 'Standard Burkina ETA',
                'zone_id' => $zoneId,
                'calculation_method' => 'distance_based',
                'minimum_delivery_time' => 20,
                'preparation_buffer' => 10,
                'transit_buffer' => 10,
                'time_gap' => 15,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($eta) {
                DB::table('eta_configurations')->where('id', $etaId)->update(['status' => 1]);
            }
            DB::table('eta_configuration_module')->updateOrInsert(
                ['eta_configuration_id' => $etaId, 'module_id' => 1],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        DB::table('translations')
            ->where('translationable_type', Zone::class)
            ->where('translationable_id', $ouaga->id)
            ->whereIn('key', ['name', 'display_name'])
            ->update(['value' => 'Ouagadougou']);
    }

    private function seedDemoUserAndStore(): User
    {
        $user = User::firstOrCreate(
            ['phone' => '+22670000001'],
            [
                'f_name' => 'Moussa',
                'l_name' => 'Ouédraogo',
                'email' => 'moussa@superapp.bf',
                'password' => Hash::make('12345678'),
                'status' => 1,
                'is_phone_verified' => 1,
                'zone_id' => 1,
            ]
        );

        DB::table('stores')->where('id', 1)->update([
            'name' => 'Boutique Faso Ouaga',
            'address' => 'Avenue Kwamé Nkrumah, Ouagadougou',
            'latitude' => '12.3714',
            'longitude' => '-1.5197',
            'zone_id' => 1,
            'status' => 1,
            'active' => 1,
        ]);

        return $user;
    }

    private function seedClassifieds(int $userId): void
    {
        $cars = ClassifiedCategory::firstOrCreate(
            ['slug' => 'voitures-motos'],
            ['name' => 'Voitures & Motos', 'vertical_type' => 'classifieds', 'voice_prompt_key' => 'cat_cars', 'status' => 1, 'sort_order' => 1]
        );
        $phones = ClassifiedCategory::firstOrCreate(
            ['slug' => 'telephones-electronique'],
            ['name' => 'Téléphones & Électronique', 'vertical_type' => 'classifieds', 'voice_prompt_key' => 'cat_phones', 'status' => 1, 'sort_order' => 2]
        );
        $housing = ClassifiedCategory::firstOrCreate(
            ['slug' => 'immobilier-maisons'],
            ['name' => 'Immobilier & Maisons', 'vertical_type' => 'housing', 'voice_prompt_key' => 'cat_housing', 'status' => 1, 'sort_order' => 3]
        );

        ClassifiedAttribute::firstOrCreate(
            ['classified_category_id' => $cars->id, 'field_key' => 'marque'],
            ['name' => 'Marque', 'field_type' => 'text', 'is_required' => 1, 'status' => 1, 'sort_order' => 1]
        );
        ClassifiedAttribute::firstOrCreate(
            ['classified_category_id' => $cars->id, 'field_key' => 'annee'],
            ['name' => 'Année', 'field_type' => 'number', 'is_required' => 1, 'status' => 1, 'sort_order' => 2]
        );
        ClassifiedAttribute::firstOrCreate(
            ['classified_category_id' => $phones->id, 'field_key' => 'stockage'],
            ['name' => 'Stockage', 'field_type' => 'select', 'options_json' => ['64 Go', '128 Go', '256 Go'], 'is_required' => 1, 'status' => 1, 'sort_order' => 1]
        );
        ClassifiedAttribute::firstOrCreate(
            ['classified_category_id' => $housing->id, 'field_key' => 'quartier'],
            ['name' => 'Quartier', 'field_type' => 'text', 'is_required' => 1, 'status' => 1, 'sort_order' => 1]
        );

        ClassifiedListing::firstOrCreate(
            ['title' => 'Toyota Corolla 2018 — Ouaga 2000'],
            [
                'user_id' => $userId,
                'classified_category_id' => $cars->id,
                'zone_id' => 1,
                'description' => 'Voiture très propre, climatisation glacée, papiers à jour à Ouagadougou.',
                'price' => 4500000,
                'is_negotiable' => 1,
                'condition' => 'used',
                'attributes_json' => ['marque' => 'Toyota', 'annee' => 2018],
                'latitude' => '12.3382',
                'longitude' => '-1.5030',
                'address_text' => 'Ouaga 2000, Ouagadougou',
                'approval_status' => 'approved',
                'status' => 1,
                'is_boosted' => 1,
            ]
        );

        ClassifiedListing::firstOrCreate(
            ['title' => 'iPhone 14 Pro 256 Go — Comme Neuf'],
            [
                'user_id' => $userId,
                'classified_category_id' => $phones->id,
                'zone_id' => 1,
                'description' => 'Batterie 96%, débloqué tout réseau Orange & Moov.',
                'price' => 385000,
                'is_negotiable' => 1,
                'condition' => 'used',
                'attributes_json' => ['stockage' => '256 Go'],
                'latitude' => '12.3714',
                'longitude' => '-1.5197',
                'address_text' => 'Centre-ville, Ouagadougou',
                'approval_status' => 'approved',
                'status' => 1,
            ]
        );

        ClassifiedListing::firstOrCreate(
            ['title' => 'Villa 3 Chambres à Louer — Patte d’Oie'],
            [
                'user_id' => $userId,
                'classified_category_id' => $housing->id,
                'zone_id' => 1,
                'description' => 'Cour pavée, garage 2 voitures, eau et électricité SONABEL.',
                'price' => 250000,
                'is_negotiable' => 1,
                'condition' => 'new',
                'attributes_json' => ['quartier' => "Patte d'Oie"],
                'latitude' => '12.3450',
                'longitude' => '-1.5310',
                'address_text' => "Patte d'Oie, Ouagadougou",
                'approval_status' => 'approved',
                'status' => 1,
            ]
        );
    }

    private function seedReelsAndLive(int $userId): void
    {
        Reel::firstOrCreate(
            ['description' => 'Nouveautés Boutique Faso Ouaga — Livraison express 30 min! #Ouagadougou #SuperApp'],
            [
                'store_id' => 1,
                'module_id' => 1,
                'module_type' => 'grocery',
                'video' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerBlazes.mp4',
                'hls_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerBlazes.mp4',
                'low_data_video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerBlazes.mp4',
                'is_always_visible' => 1,
                'status' => 1,
                'order_now_button' => 1,
                'total_views' => 1240,
                'total_likes' => 185,
            ]
        );

        Reel::firstOrCreate(
            ['description' => 'Promo Téléphones & Accessoires — Paiement Orange Money / Moov Money sécurisé!'],
            [
                'store_id' => 1,
                'module_id' => 1,
                'module_type' => 'grocery',
                'video' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerEscapes.mp4',
                'hls_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerEscapes.mp4',
                'low_data_video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerEscapes.mp4',
                'is_always_visible' => 1,
                'status' => 1,
                'order_now_button' => 1,
                'total_views' => 890,
                'total_likes' => 94,
            ]
        );

        LiveStream::firstOrCreate(
            ['stream_key' => 'superapp-ouaga-live-demo'],
            [
                'host_type' => 'store',
                'host_id' => 1,
                'zone_id' => 1,
                'title' => 'LIVE Ouagadougou — Vente Flash Boutique Faso',
                'channel_name' => 'superapp-ouaga-live-demo',
                'hls_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerBlazes.mp4',
                'status' => 'live',
                'viewer_count' => 42,
                'started_at' => now(),
            ]
        );
    }

    private function seedVoicePacks(): void
    {
        $prompts = [
            ['prompt_key' => 'home_welcome', 'scope' => 'ui', 'language' => 'fr', 'title' => 'Bienvenue sur SuperApp Burkina Faso', 'audio_file' => 'demo_welcome_fr.mp3', 'duration_sec' => 5],
            ['prompt_key' => 'classifieds_intro', 'scope' => 'classifieds', 'language' => 'fr', 'title' => 'Appuyez sur le micro pour publier votre annonce', 'audio_file' => 'demo_classifieds_fr.mp3', 'duration_sec' => 6],
            ['prompt_key' => 'escrow_otp_help', 'scope' => 'checkout', 'language' => 'moore', 'title' => 'Donnez le code à 4 chiffres au livreur après vérification', 'audio_file' => 'demo_escrow_moore.mp3', 'duration_sec' => 7],
        ];

        foreach ($prompts as $prompt) {
            VoicePack::firstOrCreate(
                ['prompt_key' => $prompt['prompt_key'], 'language' => $prompt['language']],
                $prompt + ['status' => 1, 'version' => 1]
            );
        }
    }

    private function seedMonetization(int $userId): void
    {
        $packages = [
            ['name' => 'Boost 24 Heures', 'duration_hours' => 24, 'price_xof' => 500, 'priority_weight' => 1],
            ['name' => 'Boost 7 Jours', 'duration_hours' => 168, 'price_xof' => 2500, 'priority_weight' => 3],
            ['name' => 'Vedette 30 Jours', 'duration_hours' => 720, 'price_xof' => 8000, 'priority_weight' => 5],
        ];

        foreach ($packages as $pkg) {
            BoostPackage::firstOrCreate(['name' => $pkg['name']], $pkg + ['status' => 1]);
        }

        SponsoredVideoAd::firstOrCreate(
            ['title' => 'Orange Money Burkina — Paiement 100% Sécurisé'],
            [
                'advertiser_id' => $userId,
                'video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerFun.mp4',
                'target_city' => 'Ouagadougou',
                'target_language' => 'fr',
                'budget_xof' => 50000,
                'approval_status' => 'approved',
                'status' => 'active',
            ]
        );
    }

    private function seedEscrowHubs(): void
    {
        $hubs = [
            ['city_name' => 'Ouagadougou', 'hub_name' => 'Gare Routière STMB Ouaga', 'carrier_name' => 'STMB', 'address_text' => 'Avenue de la Liberté, Ouagadougou', 'contact_phone' => '+22625300001', 'base_fee_xof' => 1500],
            ['city_name' => 'Bobo-Dioulasso', 'hub_name' => 'Gare TCV Bobo-Dioulasso', 'carrier_name' => 'TCV', 'address_text' => 'Boulevard de la Révolution, Bobo-Dioulasso', 'contact_phone' => '+22620970002', 'base_fee_xof' => 2000],
            ['city_name' => 'Koudougou', 'hub_name' => 'Gare Rakieta Koudougou', 'carrier_name' => 'Rakieta', 'address_text' => 'Centre-ville, Koudougou', 'contact_phone' => '+22625440003', 'base_fee_xof' => 1500],
        ];

        foreach ($hubs as $hub) {
            IntercityHub::firstOrCreate(['hub_name' => $hub['hub_name']], $hub + ['status' => 1]);
        }
    }
}
