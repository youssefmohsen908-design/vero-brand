<?php

namespace App\Models;

use App\Support\Media;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    protected $fillable = ['title', 'subtitle', 'image_path', 'link_url', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\CatalogCache::flush());
        static::deleted(fn () => \App\Support\CatalogCache::flush());
    }

    /**
     * Only relative paths or https URLs are rendered, so a bad link_url can never
     * become a javascript: or other unsafe href.
     */
    public function getSafeLinkAttribute(): string
    {
        $url = (string) $this->link_url;
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $url;
        }
        if (str_starts_with($url, 'https://')) {
            return $url;
        }
        return route('shop');
    }

    public function getImageUrlAttribute(): ?string
    {
        return Media::url($this->image_path);
    }
}
