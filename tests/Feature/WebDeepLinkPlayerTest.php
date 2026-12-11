<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Classifieds\Entities\ClassifiedCategory;
use Modules\Classifieds\Entities\ClassifiedListing;
use Modules\ReelsModule\Entities\LiveStream;
use Modules\ReelsModule\Entities\LiveStreamPinnedItem;
use Tests\TestCase;

class WebDeepLinkPlayerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_shareable_video_and_live_web_deep_links_render_opengraph_and_cta(): void
    {
        $user = User::create([
            'f_name' => 'Kader',
            'l_name' => 'Ballo',
            'phone' => '+22676' . random_int(100000, 999999),
            'email' => 'kader.' . uniqid() . '@example.com',
            'password' => Hash::make('Secret123!'),
        ]);

        $cat = ClassifiedCategory::create([
            'name' => 'Moto',
            'slug' => 'moto-' . uniqid(),
            'vertical_type' => 'cars',
            'status' => true,
        ]);

        $listing = ClassifiedListing::create([
            'user_id' => $user->id,
            'classified_category_id' => $cat->id,
            'title' => 'Yamaha Sirius Ouaga',
            'price' => 450000,
            'approval_status' => 'approved',
            'status' => 'active',
        ]);

        $videoRes = $this->get("/v/{$listing->id}");
        $videoRes->assertStatus(200)
            ->assertSee('Yamaha Sirius Ouaga')
            ->assertSee('450,000 FCFA')
            ->assertSee("superapp://v/{$listing->id}");

        $stream = LiveStream::create([
            'host_type' => 'user',
            'host_id' => $user->id,
            'title' => 'Bobo Market Live',
            'stream_key' => 'key_' . Str::random(12),
            'channel_name' => 'ch-bobo',
            'status' => 'live',
            'started_at' => now(),
        ]);

        LiveStreamPinnedItem::create([
            'live_stream_id' => $stream->id,
            'item_type' => 'classified',
            'item_id' => $listing->id,
            'pinned_price' => 420000,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $liveRes = $this->get("/l/{$stream->id}");
        $liveRes->assertStatus(200)
            ->assertSee('Bobo Market Live')
            ->assertSee('420,000 FCFA')
            ->assertSee("superapp://l/{$stream->id}");
    }
}
