<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Support\CatalogCache;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /cart',
            'Disallow: /checkout',
            'Disallow: /orders',
            'Disallow: /profile',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /assistant',
            '',
            'Sitemap: ' . route('sitemap'),
        ];

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        // Up to 5,000 products: built once per hour (or after the next catalogue change), never per request.
        $xml = CatalogCache::remember('sitemap', function () {
            $urls = [[route('home'), null], [route('shop'), null], [route('about'), null], [route('contact'), null], [route('privacy'), null], [route('terms'), null]];

            foreach (Category::where('is_active', true)->get(['slug', 'updated_at']) as $c) {
                $urls[] = [route('shop', $c->slug), $c->updated_at];
            }
            foreach (Product::where('is_available', true)->limit(5000)->get(['id', 'updated_at']) as $p) {
                $urls[] = [route('shop.item', $p), $p->updated_at];
            }

            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            foreach ($urls as [$loc, $date]) {
                $xml .= '  <url><loc>' . e($loc) . '</loc>' . ($date ? '<lastmod>' . $date->toAtomString() . '</lastmod>' : '') . "</url>\n";
            }

            return $xml . '</urlset>' . "\n";
        }, 3600);

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
