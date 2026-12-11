<?php

namespace App\Models;

use App\Traits\Report\ReportFilterTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class OrderDetail extends Model
{
    use HasFactory, ReportFilterTrait;

    protected $casts = [
        'price' => 'float',
        'discount_on_item' => 'float',
        'total_add_on_price' => 'float',
        'tax_amount' => 'float',
        'item_id'=> 'integer',
        'order_id'=> 'integer',
        'quantity'=>'integer',
        'item_campaign_id'=>'integer'
    ];

    protected $primaryKey   = 'id';

    private const SNAPSHOT_LIMIT = 60000;

    public static function snapshotFor(mixed $product): string
    {
        $json = json_encode($product);

        if (strlen($json) <= self::SNAPSHOT_LIMIT) {
            return $json;
        }

        $data = json_decode($json, true);

        if (! is_array($data)) {
            return $json;
        }

        foreach (['description', 'short_description'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($data[$key])))), 0, 500);
            }
        }

        $json = json_encode($data);
        $keep = ['id', 'name', 'image', 'images', 'unit', 'unit_type', 'unit_id', 'price', 'store_id', 'module_id', 'category_id', 'category_ids', 'variations', 'choice_options', 'attributes'];

        while (strlen($json) > self::SNAPSHOT_LIMIT) {
            $sizes = [];

            foreach ($data as $key => $value) {
                if (! in_array($key, $keep, true) && $value !== null) {
                    $sizes[$key] = strlen(json_encode($value));
                }
            }

            if (! $sizes) {
                break;
            }

            arsort($sizes);
            $data[array_key_first($sizes)] = null;
            $json = json_encode($data);
        }

        return $json;
    }

    public function getItemDetailsAttribute($value)
    {
        if (! is_string($value) || $value === '' || json_decode($value) !== null || json_last_error() === JSON_ERROR_NONE) {
            return $value;
        }

        $repaired = [];

        if (preg_match('/^\{"id":(\d+)/', $value, $id)) {
            $repaired['id'] = (int) $id[1];
        }

        foreach (['name', 'unit_type', 'title'] as $key) {
            if ($key === 'title' && isset($repaired['name'])) {
                continue;
            }

            if (preg_match('/"'.$key.'":"((?:[^"\\\\]|\\\\.)*)"/', $value, $found)) {
                $decoded = json_decode('"'.$found[1].'"');

                if (is_string($decoded) && $decoded !== '') {
                    $repaired[$key] = $decoded;
                }
            }
        }

        return $repaired ? json_encode($repaired) : $value;
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
    public function vendor()
    {
        return $this->order->store();
    }
    public function item()
    {
        return $this->belongsTo(Item::class,'item_id');
    }
    public function campaign()
    {
        return $this->belongsTo(ItemCampaign::class, 'item_campaign_id');
    }

    public function stockItem(Order $order): Item|ItemCampaign|PharmacyStoreItem|null
    {
        if ($order->module?->module_type === 'pharmacy' && ! $this->item_campaign_id) {
            return PharmacyStoreItem::where('store_id', $order->store_id)->where('item_id', $this->item_id)->lockForUpdate()->first();
        }

        return $this->campaign ?? $this->item;
    }

    protected static function boot(){
        parent::boot();
        static::addGlobalScope('order', function (Builder $builder) {
            $builder->Has('order');
        });
    }
}
