<?php

namespace App\Models;

use App\Support\CatalogCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    protected $fillable = ['product_id', 'size', 'color', 'stock_quantity', 'is_available'];

    protected $casts = ['is_available' => 'boolean', 'stock_quantity' => 'integer'];

    protected static function booted(): void
    {
        $refresh = fn () => CatalogCache::flush();
        static::saved($refresh);
        static::deleted($refresh);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Available and in stock (null stock = not tracked). */
    public function scopePurchasable(Builder $query): Builder
    {
        return $query->where('is_available', true)
            ->where(fn ($w) => $w->whereNull('stock_quantity')->orWhere('stock_quantity', '>', 0));
    }

    public function isPurchasable(): bool
    {
        return $this->is_available && ($this->stock_quantity === null || $this->stock_quantity > 0);
    }
}
