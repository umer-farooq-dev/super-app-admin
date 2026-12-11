<?php

namespace Modules\Rental\Entities;

use App\CentralLogics\Helpers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A customer's driving licence or identity document, reused across self-driven trips. */
class RentalCustomerDocument extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';

    public const IMAGE_DIR = 'rental-customer-document';

    protected $table = 'rental_customer_documents';

    protected $guarded = ['id'];

    protected $casts = [
        'user_id' => 'integer',
        'expiry_date' => 'date',
        'approved_at' => 'datetime',
        'approved_by_id' => 'integer',
        'images' => 'array',
    ];

    public const MAX_FILES = 4;

    public function isExpired(?\Carbon\CarbonInterface $at = null): bool
    {
        return $this->expiry_date->copy()->endOfDay()->lt($at ?? now());
    }

    /** Valid (not expired) and approved by a provider or the admin on an earlier trip. */
    public function isApproved(): bool
    {
        return $this->status === self::APPROVED && ! $this->isExpired();
    }

    /**
     * The document's files with their URLs, in upload order.
     *
     * @return list<array{name: string, type: string, url: ?string}>
     */
    public function files(): array
    {
        return array_values(array_map(fn (array $file) => [
            'name' => $file['name'],
            'type' => $file['type'] ?? 'image',
            'url' => Helpers::get_full_url(self::IMAGE_DIR, $file['name'], $this->storage),
        ], array_filter((array) $this->images, fn ($file) => is_array($file) && ! empty($file['name']))));
    }

    /**
     * Whether a stored file is still there (panel only). S3 is not probed — one request per file is
     * too slow for a list — so its files count as available.
     */
    public function fileAvailable(string $name): bool
    {
        return $this->storage === 's3' || Storage::disk('public')->exists(self::IMAGE_DIR.'/'.$name);
    }

    /** The first image (not a pdf), for a thumbnail. */
    public function firstImageUrl(): ?string
    {
        foreach ($this->files() as $file) {
            if ($file['type'] === 'image') {
                return $file['url'];
            }
        }

        return null;
    }
}
