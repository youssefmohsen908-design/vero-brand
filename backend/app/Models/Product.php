<?php

namespace App\Models;

use App\Support\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    public const NAMES_CACHE_KEY = 'assistant.product_names';

    protected static function booted(): void
    {
        $refresh = function () {
            \Illuminate\Support\Facades\Cache::forget(self::NAMES_CACHE_KEY);
            \App\Support\CatalogCache::flush();
        };
        static::saved($refresh);
        static::deleted($refresh);
    }

    protected $fillable = ['category_id', 'name', 'description', 'price', 'image_path', 'is_available', 'is_featured', 'stock_quantity', 'gallery_images', 'available_colors'];

    protected $casts = [
        'price' => 'decimal:2',
        'is_available' => 'boolean',
        'is_featured' => 'boolean',
        'gallery_images' => 'array',
        'available_colors' => 'array',
    ];

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('color')->orderBy('size');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function getGalleryUrlsAttribute(): array
    {
        $paths = array_values(array_filter(array_merge([$this->image_path], $this->gallery_images ?? [])));
        return array_values(array_map(fn ($path) => Media::url($path), array_unique($paths)));
    }

    public function getImageUrlAttribute(): ?string
    {
        return Media::url($this->image_path);
    }
}
