<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Support\CatalogCache;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        // The home page is identical for every visitor, so it is built once per cache window.
        $data = CatalogCache::remember('home', fn () => [
            'banners' => Banner::where('is_active', true)->orderBy('sort_order')->limit(3)->get(),
            'categories' => Category::where('is_active', true)
                ->orderBy('sort_order')
                ->withCount(['products as available_products_count' => fn ($q) => $q->where('is_available', true)])
                ->get(),
            'featured' => Product::where('is_available', true)->where('is_featured', true)
                ->with('category')->latest()->limit(8)->get(),
            'latest' => Product::where('is_available', true)->with('category')->latest()->limit(8)->get(),
        ]);

        return view('home', $data);
    }
}
