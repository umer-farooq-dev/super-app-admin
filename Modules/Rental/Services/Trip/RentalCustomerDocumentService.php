<?php

namespace Modules\Rental\Services\Trip;

use App\Services\BaseService;
use App\Support\Storage\FileStorage;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\RentalCustomerDocument;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Support\RentalCustomerDocuments;

/**
 * A customer's driving licence and identity documents for self-driven trips (charges plan step 4).
 *
 *  - Uploaded from the customer app / web only (no panel upload), one per type, replaced in place.
 *  - What is required comes from Rental Booking Setup (`RentalCustomerDocuments::settings()`):
 *    a driving licence, and one identity document of an accepted type.
 *  - A self-driven booking needs them on file and not expired; the trip keeps which ones it used.
 *  - A provider (or the admin) confirming the trip approves them (C-D20); the approval carries over
 *    to later trips until the document expires or is replaced (C-D11). Deny = cancel with a reason.
 */
class RentalCustomerDocumentService extends BaseService
{
    public const LICENCE = 'driving_license';

    public const TYPES = [self::LICENCE, RentalCustomerDocuments::NATIONAL_ID, RentalCustomerDocuments::PASSPORT];

    /** Each file: jpg, jpeg, png or pdf, up to 2 MB (Figma). */
    public const FILE_EXTENSIONS = 'jpg,jpeg,png,pdf';

    public const MAX_FILE_MB = 2;

    /** Where `preloadForTrips()` puts a trip's documents, read by `forTrip()`. */
    private const TRIP_DOCUMENTS = 'preloadedCustomerDocuments';

    /** @return Collection<string, RentalCustomerDocument> keyed by type */
    public function forUser(mixed $userId): Collection
    {
        return RentalCustomerDocument::where('user_id', $userId)->get()->keyBy('type');
    }

    /**
     * Creates or updates the customer's document of that type with 1–4 files: the files named in
     * `$keep` stay, `$uploads` are added, the rest are deleted. Any update needs approval again.
     *
     * @param list<string>       $keep    names of the document's current files to keep
     * @param list<UploadedFile> $uploads new files (jpg, jpeg, png, pdf)
     */
    public function save(int $userId, array $data, array $keep, array $uploads): RentalCustomerDocument
    {
        return DB::transaction(function () use ($userId, $data, $keep, $uploads) {
            $document = RentalCustomerDocument::firstOrNew(['user_id' => $userId, 'type' => $data['type']]);
            $current = collect((array) $document->images)->keyBy('name');
            $kept = $current->only($keep)->values();
            $removed = $current->except($keep)->keys();

            $added = collect($uploads)->map(fn (UploadedFile $file) => [
                'name' => FileStorage::upload(RentalCustomerDocument::IMAGE_DIR.'/', $file, self::MAX_FILE_MB, self::FILE_EXTENSIONS),
                'type' => strtolower($file->getClientOriginalExtension()) === 'pdf' ? 'pdf' : 'image',
            ]);

            $document->fill([
                'number' => $data['number'],
                'expiry_date' => $data['expiry_date'],
                'images' => $kept->concat($added)->take(RentalCustomerDocument::MAX_FILES)->values()->all(),
                'storage' => FileStorage::getDisk(),
                'status' => RentalCustomerDocument::PENDING,
                'approved_by' => null,
                'approved_by_id' => null,
                'approved_at' => null,
            ])->save();

            foreach ($removed as $name) {
                FileStorage::delete(RentalCustomerDocument::IMAGE_DIR.'/', $name);
            }

            return $document;
        });
    }

    /** Names of the customer's current files of that type (the ones the app may keep). */
    public function currentFileNames(int $userId, string $type): array
    {
        $images = RentalCustomerDocument::where(['user_id' => $userId, 'type' => $type])->value('images');

        return array_column((array) (is_string($images) ? json_decode($images, true) : $images), 'name');
    }

    /**
     * What the customer still has to upload for a self-driven trip.
     *
     * @return array{requirements: array, missing: list<string>, expired: list<string>, licence_ends_before_trip: bool, ready: bool, document_ids: list<int>}
     */
    public function readiness(mixed $userId, ?CarbonInterface $until = null): array
    {
        return $this->readinessFrom($userId ? $this->forUser($userId) : collect(), $until);
    }

    /**
     * `readiness()` over the customer's documents already loaded (keyed by type).
     *
     * `missing` names every type that isn't ready, same as before; `expired` is the subset of
     * those that are on file but past their expiry date, rather than never uploaded at all, so
     * the refusal message can tell a customer to renew instead of upload from scratch.
     *
     * @return array{requirements: array, missing: list<string>, expired: list<string>, licence_ends_before_trip: bool, ready: bool, document_ids: list<int>}
     */
    private function readinessFrom(Collection $documents, ?CarbonInterface $until = null): array
    {
        $settings = RentalCustomerDocuments::settings();
        $valid = $documents->reject(fn ($document) => $document->isExpired());
        $notReady = [];
        $use = [];
        $endsBeforeTrip = false;

        if ($settings['driving_license']) {
            $licence = $valid->get(self::LICENCE);
            if ($licence && $until && $licence->isExpired($until)) {
                $licence = null;
                $endsBeforeTrip = true;
            }
            $licence ? $use[] = $licence->id : $notReady[self::LICENCE] = $documents->has(self::LICENCE);
        }

        if ($settings['identity']['status']) {
            // Any accepted identity type will do; an approved one first, so no new review is needed.
            // (filter, not only(): on an Eloquent collection only() matches model ids, not keys)
            $identity = $valid->filter(fn ($document) => in_array($document->type, $settings['identity']['types'], true))
                ->sortByDesc(fn ($document) => [$document->isApproved(), $document->updated_at?->timestamp])
                ->first();

            if ($identity) {
                $use[] = $identity->id;
            } else {
                $notReady['identity'] = $documents->contains(fn ($document) => in_array($document->type, $settings['identity']['types'], true));
            }
        }

        return [
            'requirements' => $settings,
            'missing' => array_keys($notReady),
            'expired' => array_keys(array_filter($notReady)),
            'licence_ends_before_trip' => $endsBeforeTrip,
            'ready' => $notReady === [],
            'document_ids' => $use,
        ];
    }

    /**
     * Human message naming what is missing, for a refused booking or confirmation. `$expired` is
     * the subset of `$missing` that is on file but past its expiry date — those get told to renew
     * instead of "upload", since "already uploaded, still rejected" is the confusing case.
     */
    public function missingMessage(array $missing, array $expired = []): string
    {
        $label = fn ($key) => $key === self::LICENCE ? translate('messages.Driving license') : translate('messages.Identity document');
        $toUpload = array_values(array_diff($missing, $expired));
        $toRenew = array_values(array_intersect($missing, $expired));
        $sentences = [];

        if ($toUpload !== []) {
            $sentences[] = translate('messages.Upload a valid').' '.implode(', ', array_map($label, $toUpload)).' '.translate('messages.to book a self driven trip');
        }

        if ($toRenew !== []) {
            $sentences[] = implode(', ', array_map($label, $toRenew)).' '.translate('messages.has expired. Upload a new one to book a self driven trip');
        }

        return implode(' ', $sentences);
    }

    /**
     * Whether this trip needed documents: a self-driven trip booked with some, or one the platform
     * requires them for. Trip pages and the API show the documents section only then.
     */
    public function tripNeedsDocuments(Trips $trip): bool
    {
        if ($trip->driven_by !== \Modules\Rental\Support\RentalTripTypes::SELF) {
            return false;
        }

        $settings = RentalCustomerDocuments::settings();

        return (array) $trip->customer_document_ids !== [] || $settings['driving_license'] || $settings['identity']['status'];
    }

    /** The documents a trip was booked with (or, failing that, the customer's current valid ones). */
    public function forTrip(Trips $trip): Collection
    {
        if ($trip->relationLoaded(self::TRIP_DOCUMENTS)) {
            return $trip->getRelation(self::TRIP_DOCUMENTS);
        }

        $ids = (array) $trip->customer_document_ids;
        if ($ids === []) {
            $ids = $this->readiness($trip->is_guest ? null : $trip->user_id)['document_ids'];
        }

        return RentalCustomerDocument::whereIn('id', $ids)->get();
    }

    /**
     * `forTrip()` for a page of trips in one query (customer trip list), so each row's documents
     * block reads what is already loaded instead of querying per trip.
     */
    public function preloadForTrips(Collection $trips): void
    {
        $trips = $trips->filter(fn (Trips $trip) => $this->tripNeedsDocuments($trip));
        if ($trips->isEmpty()) {
            return;
        }

        $userIds = $trips->reject(fn (Trips $trip) => $trip->is_guest)->pluck('user_id')->filter()->unique()->values();
        $ids = $trips->flatMap(fn (Trips $trip) => (array) $trip->customer_document_ids)->unique()->values();
        $documents = RentalCustomerDocument::query()
            ->where(fn ($query) => $query->whereIn('user_id', $userIds)->orWhereIn('id', $ids))
            ->get();

        foreach ($trips as $trip) {
            $tripIds = (array) $trip->customer_document_ids;
            if ($tripIds === []) {
                $own = $trip->is_guest ? collect() : $documents->where('user_id', $trip->user_id)->keyBy('type');
                $tripIds = $this->readinessFrom($own)['document_ids'];
            }

            $trip->setRelation(self::TRIP_DOCUMENTS, $documents->whereIn('id', $tripIds)->values());
        }
    }

    /**
     * Confirming a self-driven trip approves its documents. Refuses (returns the reason) when one
     * has expired or been removed since booking; the customer re-uploads and the trip is confirmed then.
     *
     * @param string $by admin | vendor
     */
    public function approveForTrip(Trips $trip, string $by, ?int $byId = null): ?string
    {
        $readiness = $this->readiness($trip->is_guest ? null : $trip->user_id);
        if (! $readiness['ready']) {
            return $this->missingMessage($readiness['missing'], $readiness['expired']);
        }

        $documents = $this->forTrip($trip)->reject(fn ($document) => $document->isExpired());
        if ($documents->isEmpty() && $readiness['document_ids'] !== []) {
            $documents = RentalCustomerDocument::whereIn('id', $readiness['document_ids'])->get();
        }

        RentalCustomerDocument::whereIn('id', $documents->where('status', RentalCustomerDocument::PENDING)->pluck('id'))
            ->update(['status' => RentalCustomerDocument::APPROVED, 'approved_by' => $by, 'approved_by_id' => $byId, 'approved_at' => now()]);

        return null;
    }
}
