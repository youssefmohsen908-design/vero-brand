<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\CatalogCache;
use App\Support\Db;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function index(Request $request, ?string $category = null): View
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'sort' => 'nullable|in:newest,price_asc,price_desc,name',
            'min' => 'nullable|numeric|min:0|max:100000',
            'max' => 'nullable|numeric|min:0|max:100000',
            'size' => 'nullable|string|max:20',
            'color' => 'nullable|string|max:40',
            'in_stock' => 'nullable|boolean',
        ]);

        $categories = CatalogCache::remember('categories', fn () => Category::where('is_active', true)->orderBy('sort_order')->get());
        $selected = $category ? $categories->firstWhere('slug', $category) : null;
        // An unknown or hidden category is a real 404 (no duplicate "all products" page for SEO).
        abort_if($category !== null && $selected === null, 404);

        $q = trim((string) ($filters['q'] ?? ''));
        $sort = $filters['sort'] ?? 'newest';
        $size = trim((string) ($filters['size'] ?? '')) ?: null;
        $color = trim((string) ($filters['color'] ?? '')) ?: null;
        $inStock = $request->boolean('in_stock');

        $query = Product::where('is_available', true)
            ->with('category')
            ->withCount(['variants', 'variants as purchasable_variants_count' => function ($v) {
                $v->purchasable();
            }])
            ->when($selected, fn ($query) => $query->where('category_id', $selected->id))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('name', Db::like(), '%'.$this->like($q).'%')
                ->orWhere('description', Db::like(), '%'.$this->like($q).'%')))
            ->when(isset($filters['min']), fn ($query) => $query->where('price', '>=', $filters['min']))
            ->when(isset($filters['max']), fn ($query) => $query->where('price', '<=', $filters['max']))
            ->when($size !== null, fn ($query) => $query->whereHas('variants', fn ($v) => $v->where('size', $size)->purchasable()))
            ->when($color !== null, fn ($query) => $query->whereHas('variants', fn ($v) => $v->where('color', $color)->purchasable()))
            ->when($inStock, fn ($query) => $query->where(fn ($w) => $w
                ->whereHas('variants', fn ($v) => $v->purchasable())
                ->orWhere(fn ($x) => $x->whereDoesntHave('variants')
                    ->where(fn ($y) => $y->whereNull('stock_quantity')->orWhere('stock_quantity', '>', 0)))));

        $query = match ($sort) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'name' => $query->orderBy('name'),
            default => $query->latest()->orderByDesc('id'),
        };

        // Plain browsing is identical for everyone: cache it briefly. Filtered or deep pages are not cached.
        $page = max(1, (int) $request->query('page', 1));
        $plain = $q === '' && ! isset($filters['min']) && ! isset($filters['max'])
            && $size === null && $color === null && ! $inStock && $page <= 50;
        $products = $plain
            ? CatalogCache::remember('shop.'.($selected?->slug ?? 'all').'.'.$sort.'.'.$page, fn () => $query->paginate(12), 60)
            : $query->paginate(12);

        return view('shop.index', [
            'categories' => $categories,
            'selected' => $selected,
            'products' => $products->withQueryString(),
            'sizeOptions' => ProductVariant::whereNotNull('size')->distinct()->orderBy('size')->pluck('size'),
            'colorOptions' => ProductVariant::whereNotNull('color')->distinct()->orderBy('color')->pluck('color'),
        ]);
    }

    public function show(Product $product): View
    {
        abort_unless($product->is_available, 404);
        $product->load(['category', 'variants'])->loadCount(['variants', 'variants as purchasable_variants_count' => function ($v) {
            $v->purchasable();
        }]);

        $related = CatalogCache::remember('related.'.$product->id, fn () => Product::where('is_available', true)
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->with('category')
            ->withCount(['variants', 'variants as purchasable_variants_count' => function ($v) {
                $v->purchasable();
            }])
            ->limit(4)
            ->get());

        return view('shop.show', compact('product', 'related'));
    }

    /** Escape LIKE wildcards so user input is matched literally. */
    private function like(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
