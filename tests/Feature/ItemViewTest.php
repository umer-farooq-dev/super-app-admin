<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Item;
use App\Models\Review;
use App\Models\TempProduct;
use App\Scopes\StoreScope;
use App\Services\Item\TempProductService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ItemViewTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::find(1);
        $this->assertNotNull($this->admin, 'admin id 1 must exist');
    }

    private function open(mixed $id): string
    {
        return $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token])
            ->get('/admin/item/view/'.$id)
            ->assertOk()->getContent();
    }

    private function itemId(): int
    {
        return (int) Item::withoutGlobalScope(StoreScope::class)
            ->where('is_approved', 1)
            ->whereHas('store')
            ->value('id');
    }

    public function test_the_page_ships_the_detail_cards_and_the_review_table(): void
    {
        $html = $this->open($this->itemId());

        $this->assertStringContainsString('idt-specs', $html);
        $this->assertStringContainsString('idt-metrics', $html);
        $this->assertStringContainsString('idt-store', $html);
        $this->assertStringContainsString('table-head', $html);
        $this->assertStringContainsString('page-area', $html, 'the review list is paginated');
    }

    public function test_a_reviewed_item_renders_its_rating_breakdown(): void
    {
        $item_id = Review::query()->value('item_id');

        if (! $item_id) {
            $this->markTestSkipped('no review to render');
        }

        $html = $this->open($item_id);

        $this->assertStringContainsString('idt-rating__value', $html);
        $this->assertStringContainsString('rvw-bar__fill', $html);
        $this->assertStringContainsString('status_form_alert', $html, 'each review keeps its visibility switch');
        $this->assertStringContainsString('data-label-on', $html, 'the switch names the state it sets');
    }

    public function test_an_item_awaiting_approval_links_to_its_request(): void
    {
        $request = TempProduct::withoutGlobalScope(StoreScope::class)->whereNotNull('item_id')->first();

        if (! $request) {
            $this->markTestSkipped('no pending item request');
        }

        $this->assertSame(
            $request->id,
            app(TempProductService::class)->pendingRequestIdFor($request->item_id)
        );

        $this->assertStringContainsString(
            route('admin.item.requested_item_view', ['id' => $request->id]),
            $this->open($request->item_id)
        );
    }

    public function test_the_review_export_carries_the_current_query(): void
    {
        $item_id = $this->itemId();
        $html = $this->open($item_id);

        $export = str_replace('&amp;', '&', $html);

        $this->assertStringContainsString(route('admin.item.item_wise_reviews_export').'?', $export);
        $this->assertStringContainsString('type=excel', $export);
        $this->assertStringContainsString('id='.$item_id, $export);
        $this->assertStringNotContainsString('0=', $export, 'the query string is merged, not appended positionally');
    }

    public function test_the_header_carries_the_status_and_new_tag_switches_and_the_delete(): void
    {
        $item = Item::withoutGlobalScope(StoreScope::class)->findOrFail($this->itemId());
        $html = str_replace('&amp;', '&', $this->open($item->id));

        $this->assertStringContainsString(route('admin.item.status', [$item->id, $item->status ? 0 : 1]), $html);
        $this->assertStringContainsString(route('admin.item.new-tag', [$item->id, $item->new_tag ? 0 : 1]), $html);
        $this->assertStringContainsString('data-confirm-on', $html, 'each switch asks before it flips');
        $this->assertStringContainsString(route('admin.item.delete', [$item->id]), $html);
        $this->assertStringContainsString('name="from_detail"', $html, 'a delete from here must not land back on a 404');
        $this->assertStringContainsString('idt-hero__rating', $html);
    }

    public function test_the_new_tag_switch_sets_the_flag_it_names(): void
    {
        $item_id = $this->itemId();

        foreach ([1, 0] as $state) {
            $this->actingAs($this->admin, 'admin')
                ->withSession(['login_remember_token' => $this->admin->login_remember_token])
                ->get(route('admin.item.new-tag', [$item_id, $state]))
                ->assertRedirect();

            $this->assertSame($state, Item::withoutGlobalScope(StoreScope::class)->find($item_id)->new_tag);
        }
    }

    public function test_a_delete_from_the_detail_page_returns_to_the_list(): void
    {
        $copy = Item::withoutGlobalScope(StoreScope::class)->withoutGlobalScope('translate')
            ->findOrFail($this->itemId())->replicate(['slug']);
        $copy->image = null;
        $copy->images = [];
        $copy->video = null;
        $copy->save();

        $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token])
            ->from('/admin/item/view/'.$copy->id)
            ->delete(route('admin.item.delete', [$copy->id]), ['from_detail' => 1])
            ->assertRedirect(route('admin.item.list'));

        $this->assertNull(Item::withoutGlobalScope(StoreScope::class)->find($copy->id));
    }
}
