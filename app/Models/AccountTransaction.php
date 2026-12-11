<?php

namespace App\Models;

use App\Models\Store;
use App\Models\DeliveryMan;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class   AccountTransaction extends Model
{
    use HasFactory;

    protected $casts = [
        'amount' => 'float',
        'current_balance' => 'float',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];



    /**
     * Who handed the cash over, when the row is a `store` one: the vendor.
     *
     * Cash in hand has always been the vendor's -- `AccountTransactionController::store()` resolves
     * `$store->vendor`, debits that vendor's wallet and writes the VENDOR's id into `from_id`. The
     * `from_type` string stayed 'store' and is left alone, so existing rows keep working; it is a
     * label on the column, not a claim about which table `from_id` points at.
     *
     * **Not conditional on `$this->from_type`, and that is deliberate.** Eloquent builds a
     * relation for eager loading by calling this method on a FRESH, empty model, where
     * `from_type` is null -- so a relation that branches on it takes the empty branch and
     * `with('vendor')` comes back null for every row. `store()`, `deliveryman()` and `rider()`
     * were all written that way and the collect-cash screen eager-loads all three, which is why
     * its payee column resolved to nothing at all. The branch belongs in the caller: read this
     * only when `from_type` is `store`, or you will get whichever vendor shares an id with a
     * deliveryman.
     */
    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'from_id');
    }

    /**
     * Kept for callers outside this screen. It reaches a store by matching `from_id` against
     * `stores.vendor_id`, which with one store per vendor was the vendor's store -- and with
     * several is whichever one the database hands back first. Prefer `vendor()`.
     *
     * @deprecated the cash belongs to the vendor, not to any one of their stores
     */
    public function store()
    {
        if ($this->from_type == 'store') {
            return $this->belongsTo(Store::class,'from_id','vendor_id');
        }
        return $this->belongsTo(Store::class)->whereNull('id');
    }

    /** Eager-loadable, like vendor() above: check `from_type` where you use it. */
    public function deliveryman()
    {
        return $this->belongsTo(DeliveryMan::class, 'from_id', 'id');
    }

    /** Eager-loadable, like vendor() above: check `from_type` where you use it. */
    public function rider()
    {
        return $this->belongsTo(DeliveryMan::class, 'from_id', 'id')
            ->withoutGlobalScope('delivery_only')
            ->where('is_ride', 1);
    }

}
