<?php

namespace Modules\Rental\Services\Trip;

use App\Services\BaseService;
use App\Services\System\TranslationService;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Rental\Entities\TripCancelReason;

/**
 * The admin-managed trip cancellation reasons: the list and form on the Rental Booking Setup tab,
 * and the active reasons the customer and provider apps offer when cancelling.
 */
class TripCancelReasonService extends BaseService
{
    public function __construct(
        private readonly TranslationService $translations
    ) {}

    /** Columns the admin list can be sorted by (`sort` query key); anything else keeps newest first. */
    public const SORTABLE = ['reason', 'user_type', 'status'];

    /** Page sizes the list footer offers (`per_page`), as on the other admin lists. */
    public const PER_PAGE = [10, 20, 50, 100];

    /**
     * Every reason for the admin list, newest first, optionally narrowed to a user type or a search.
     * Sorting and page size come from the list's own query string (`sort`, `direction`,
     * `per_page`) unless passed in.
     *
     * @param array{sort?: ?string, direction?: ?string, per_page?: mixed} $listing
     */
    public function adminList(?string $userType, ?string $search, ?array $listing = null): LengthAwarePaginator
    {
        $listing ??= request()->only(['sort', 'direction', 'per_page']);
        $sort = in_array($listing['sort'] ?? null, self::SORTABLE, true) ? $listing['sort'] : null;
        $direction = ($listing['direction'] ?? null) === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) ($listing['per_page'] ?? 0), self::PER_PAGE, true) ? (int) $listing['per_page'] : config('default_pagination');

        return TripCancelReason::query()
            ->when(in_array($userType, TripCancelReason::USER_TYPES, true), fn ($query) => $query->where('user_type', $userType))
            ->when(filled($search), fn ($query) => $query->where('reason', 'like', '%'.$search.'%'))
            ->when($sort, fn ($query) => $query->orderBy($sort, $direction)->orderBy('id', $direction), fn ($query) => $query->latest()->orderByDesc('id'))
            ->paginate($perPage);
    }

    /** The active reasons one user type may pick from, for the apps. */
    public function activeFor(?string $userType, array $paginate = []): LengthAwarePaginator
    {
        return TripCancelReason::where('status', 1)
            ->when(in_array($userType, TripCancelReason::USER_TYPES, true), fn ($query) => $query->where('user_type', $userType))
            ->paginate($this->pageSize($paginate), ['id', 'reason', 'user_type', 'status'], 'page', $this->pageNumber($paginate));
    }

    /**
     * True when `$text` is one of the active reasons for `$userType`, in its default text or any
     * translation — the apps send the reason's text in the customer's language.
     */
    public function isActiveReason(string $userType, ?string $text): bool
    {
        $text = trim((string) $text);
        if ($text === '') {
            return false;
        }

        return TripCancelReason::withoutTranslation()
            ->where('status', 1)
            ->where('user_type', $userType)
            ->where(fn ($match) => $match->where('reason', $text)
                ->orWhereExists(fn ($translated) => $translated->selectRaw('1')
                    ->from('translations')
                    ->where('translations.translationable_type', TripCancelReason::class)
                    ->whereColumn('translations.translationable_id', 'trip_cancel_reasons.id')
                    ->where('translations.key', 'reason')
                    ->where('translations.value', $text)))
            ->exists();
    }

    public function findForEdit(int $id): TripCancelReason
    {
        return TripCancelReason::withAllTranslations()->findOrFail($id);
    }

    /**
     * @param array{reason: string, user_type: string} $data the default-language reason and its user type
     * @param array $translationInput the request's reason[] / lang[] pair, for the other languages
     */
    public function save(?TripCancelReason $reason, array $data, array $translationInput): TripCancelReason
    {
        $reason ??= new TripCancelReason();
        $reason->reason = $data['reason'];
        $reason->user_type = $data['user_type'];
        $reason->save();

        $this->translations->addOrUpdate($translationInput, 'reason', 'reason', TripCancelReason::class, $reason->id, $reason->getRawOriginal('reason'), true);

        return $reason;
    }

    public function setStatus(int $id, bool $status): void
    {
        TripCancelReason::whereKey($id)->firstOrFail()->update(['status' => (int) $status]);
    }

    public function delete(int $id): void
    {
        $reason = TripCancelReason::withoutTranslation()->findOrFail($id);
        $reason->translations()->delete();
        $reason->delete();
    }
}
