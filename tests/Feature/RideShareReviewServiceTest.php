<?php

namespace Tests\Feature;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\RideReview;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Review\ReviewService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Pins ReviewService now that it queries Eloquent directly.
 *
 * The methods here replaced generic repository calls — `getBy(criteria:, whereHasRelations:,
 * relations:, orderBy:, limit:, offset:)` and friends — so the rules those calls encoded are
 * no longer visible at the call site and need asserting somewhere. The two that matter most
 * are the ones a reader would not guess: a review whose ride row has gone is excluded from the
 * list, and the authorship fields OVERRIDE anything the client sent rather than merging under
 * it.
 */
class RideShareReviewServiceTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function service(): ReviewService
    {
        return app(ReviewService::class);
    }

    private ?RideRequest $fixtureRide = null;

    private function ride(): RideRequest
    {
        return $this->fixtureRide ??= $this->makeRide();
    }

    private function review(array $attributes = []): RideReview
    {
        return RideReview::create($attributes + [
            'ride_request_id' => $this->ride()->id,
            'given_by' => 1,
            'received_by' => 2,
            'review_for' => 'driver',
            'ride_type' => 'ride_request',
            'rating' => 5,
            'feedback' => 'ok',
        ]);
    }

    public function test_a_driver_review_is_attributed_from_the_ride_not_the_payload(): void
    {
        $ride = $this->ride();

        $this->service()->recordReview(DRIVER, $ride, ['rating' => 4, 'feedback' => 'tidy']);

        $review = RideReview::where('ride_request_id', $ride->id)->where('given_by', $ride->driver_id)->latest('id')->firstOrFail();

        $this->assertEquals($ride->driver_id, $review->given_by);
        $this->assertEquals($ride->customer_id, $review->received_by);
        $this->assertSame(CUSTOMER, $review->review_for, 'a driver reviews the customer');
        $this->assertEquals($ride->type, $review->ride_type);
        $this->assertEquals(4, $review->rating);
    }

    public function test_a_customer_review_points_the_other_way(): void
    {
        $ride = $this->ride();

        $this->service()->recordReview(CUSTOMER, $ride, ['rating' => 3]);

        $review = RideReview::where('ride_request_id', $ride->id)->where('given_by', $ride->customer_id)->latest('id')->firstOrFail();

        $this->assertEquals($ride->customer_id, $review->given_by);
        $this->assertEquals($ride->driver_id, $review->received_by);
        $this->assertSame(DRIVER, $review->review_for, 'a customer reviews the driver');
    }

    /**
     * The payload is the raw request, so a caller can name any field it likes. The five
     * authorship fields have to win over whatever arrives under the same keys, or a client
     * could file a review as somebody else against a ride it was not on.
     */
    public function test_a_client_cannot_nominate_its_own_authorship(): void
    {
        $ride = $this->ride();

        $this->service()->recordReview(DRIVER, $ride, [
            'rating' => 5,
            'given_by' => 999999,
            'received_by' => 999998,
            'ride_request_id' => 999997,
            'review_for' => 'whatever',
        ]);

        $review = RideReview::where('ride_request_id', $ride->id)->where('given_by', $ride->driver_id)->latest('id')->firstOrFail();

        $this->assertEquals($ride->driver_id, $review->given_by);
        $this->assertEquals($ride->customer_id, $review->received_by);
        $this->assertEquals($ride->id, $review->ride_request_id);
        $this->assertSame(CUSTOMER, $review->review_for);

        $this->assertSame(0, RideReview::where('given_by', 999999)->count(),
            'the spoofed author must not have been written');
    }

    public function test_the_list_returns_only_reviews_about_that_user_newest_first(): void
    {
        $mine = $this->review(['received_by' => 777001, 'created_at' => now()->subDay()]);
        $newer = $this->review(['received_by' => 777001, 'created_at' => now()]);
        $this->review(['received_by' => 777002]);

        $list = $this->service()->getList(['received_by' => 777001], ['per_page' => 500]);

        $this->assertSame([$newer->id, $mine->id], $list->pluck('id')->all(),
            'the list is scoped to the recipient and ordered newest first');
    }

    /**
     * A review whose ride row has gone must not reach the list.
     *
     * ReviewResource reads a dozen `trip.*` fields, so an orphan would serialise a null trip
     * through every one of them. The exclusion used to be a `whereHasRelations: ['trip' => []]`
     * argument; it is now a whereHas on the query.
     */
    public function test_a_review_whose_ride_is_gone_is_excluded(): void
    {
        $kept = $this->review(['received_by' => 777003]);
        $orphan = $this->review(['received_by' => 777003, 'ride_request_id' => 888888]);

        $ids = $this->service()->getList(['received_by' => 777003], ['per_page' => 500])->pluck('id')->all();

        $this->assertContains($kept->id, $ids);
        $this->assertNotContains($orphan->id, $ids, 'a review with no ride row must be excluded');
    }

    public function test_the_list_can_be_filtered_to_saved_reviews(): void
    {
        $saved = $this->review(['received_by' => 777004, 'is_saved' => 1]);
        $this->review(['received_by' => 777004, 'is_saved' => 0]);

        $this->assertSame([$saved->id],
            $this->service()->getList(['received_by' => 777004, 'is_saved' => 1], ['per_page' => 500])->pluck('id')->all());

        $this->assertCount(2, $this->service()->getList(['received_by' => 777004], ['per_page' => 500]),
            'with no filter both come back');
    }

    /**
     * The list always paginates, and an absent per_page falls back to the configured page size
     * rather than returning the whole table. This replaces the old "a null limit means every
     * row" contract, which was the one thing standing between this endpoint and an unbounded
     * response as the table grows.
     */
    public function test_the_list_always_paginates_and_defaults_to_the_configured_page_size(): void
    {
        foreach (range(1, 3) as $i) {
            $this->review(['received_by' => 777005]);
        }

        $default = $this->service()->getList(['received_by' => 777005]);
        $this->assertInstanceOf(LengthAwarePaginator::class, $default);
        $this->assertSame((int) config('default_pagination'), $default->perPage(),
            'an absent per_page must come from config, never from a hardcoded number');
        $this->assertSame(3, $default->total());

        $page = $this->service()->getList(['received_by' => 777005], ['per_page' => 2, 'page' => 1]);
        $this->assertCount(2, $page->items());
        $this->assertSame(3, $page->total());
        $this->assertSame(2, $page->lastPage());
    }

    public function test_review_for_finds_only_that_authors_review_on_that_ride(): void
    {
        $ride = $this->ride();
        $review = $this->review(['given_by' => 777006, 'ride_request_id' => $ride->id]);

        $this->assertSame($review->id, $this->service()->reviewFor($ride->id, 777006)?->id);
        $this->assertNull($this->service()->reviewFor($ride->id, 777007));
    }

    public function test_toggle_saved_flips_the_flag_both_ways(): void
    {
        $review = $this->review(['is_saved' => 0]);

        $this->service()->toggleSaved($review);
        $this->assertTrue((bool) $review->fresh()->is_saved);

        $this->service()->toggleSaved($review->fresh());
        $this->assertFalse((bool) $review->fresh()->is_saved);
    }

    public function test_submissions_by_is_scoped_to_author_and_ride(): void
    {
        $ride = $this->ride();
        $this->review(['given_by' => 777008, 'ride_request_id' => $ride->id]);
        $this->review(['given_by' => 777009, 'ride_request_id' => $ride->id]);

        $this->assertCount(1, $this->service()->submissionsBy(777008, $ride->id));
        $this->assertCount(0, $this->service()->submissionsBy(777008, 888888));
    }

    public function test_counting_received_reviews_respects_the_period(): void
    {
        $this->review(['received_by' => 777010, 'created_at' => now()->subDays(2)]);
        $this->review(['received_by' => 777010, 'created_at' => now()]);
        $this->review(['received_by' => 777011, 'created_at' => now()]);

        $this->assertSame(1, $this->service()->countReceivedBetween(
            777010, now()->subDay()->startOfDay(), now()->endOfDay()
        ));

        $this->assertSame(2, $this->service()->countReceivedBetween(
            777010, now()->subDays(5)->startOfDay(), now()->endOfDay()
        ));
    }
}
