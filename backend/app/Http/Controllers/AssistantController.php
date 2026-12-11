<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\AiStoreAssistant;
use App\Support\Db;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Vero assistant endpoint (local: no API, no key, no network). The instructions and the answer templates come from
 * resources/ai-prompts/vero-assistant.txt; product facts come from the database. Order of answers:
 *  1. a product whose exact name appears in the message           -> real price / sizes / stock + link
 *  2. a rule (intent) from the instruction file that is NOT product-aware (identity, insults, sections, support ...)
 *  3. a product-aware rule (price, size, availability...) or no rule: keyword search over real product names
 *  4. the rule's own answer, or the fixed out-of-scope reply from the file
 * Nothing is invented: prices, names, sizes and stock always come from the database.
 */
class AssistantController extends Controller
{
    public function reply(Request $request, AiStoreAssistant $assistant): JsonResponse
    {
        $message = $request->validate(['message' => 'required|string|max:1500'])['message'];
        $arabic = AiStoreAssistant::isArabic($message);

        if (! $assistant->isLoaded()) {
            return response()->json($assistant->reply($message));
        }

        if ($product = $this->mentionedProduct($message)) {
            return $this->json($assistant, $this->productReply($assistant, $product, $arabic), route('shop.item', $product, false));
        }

        $result = $assistant->reply($message);
        if (($result['matched'] ?? false) && ! ($result['product_aware'] ?? false)) {
            return response()->json($result);
        }

        $found = $this->searchProducts($assistant, $message);
        if ($found['products']->count() === 1) {
            $product = $found['products']->first();

            return $this->json($assistant, $this->productReply($assistant, $product, $arabic), route('shop.item', $product, false));
        }
        if ($found['products']->count() > 1) {
            $list = $found['products']->map(fn ($p) => $assistant->productTemplate('item', $arabic, ['name' => $p->name, 'price' => number_format((float) $p->price, 2)]))
                ->implode($arabic ? '، ' : ', ');

            return $this->json($assistant, $assistant->productTemplate('many', $arabic, ['list' => $list]), route('shop', [], false) . '?q=' . urlencode($found['word']));
        }

        return response()->json($result);
    }

    private function json(AiStoreAssistant $assistant, string $reply, string $link): JsonResponse
    {
        return response()->json(['reply' => $reply, 'link' => $link, 'local' => true, 'prompt_loaded' => $assistant->isLoaded(), 'matched' => true]);
    }

    /** Price, description, sizes/colors and stock: everything comes from the database row, formatted by the file's template. */
    private function productReply(AiStoreAssistant $assistant, Product $product, bool $arabic): string
    {
        $product->loadMissing('variants');
        $details = '';

        $description = trim((string) $product->description);
        if ($description !== '') {
            $details .= ' ' . $assistant->productTemplate('description', $arabic, ['description' => $description]);
        }

        $buyable = $product->variants->filter(fn ($v) => $v->isPurchasable());
        if ($buyable->isNotEmpty()) {
            $options = $buyable->map(fn ($v) => trim(implode(' / ', array_filter([$v->size, $v->color]))))->filter()->unique()->implode($arabic ? '، ' : ', ');
            if ($options !== '') {
                $details .= ' ' . $assistant->productTemplate('options', $arabic, ['options' => $options]);
            }
        } elseif ($product->variants->isNotEmpty() || ($product->stock_quantity !== null && (int) $product->stock_quantity <= 0)) {
            $details .= ' ' . $assistant->productTemplate('out_of_stock', $arabic);
        }

        return $assistant->productTemplate('single', $arabic, [
            'name' => $product->name,
            'price' => number_format((float) $product->price, 2),
            'details' => $details,
        ]);
    }

    /** Finds an available product whose real name appears in the message. */
    private function mentionedProduct(string $message): ?Product
    {
        $needle = mb_strtolower($message);
        $names = Cache::remember(
            Product::NAMES_CACHE_KEY,
            60,
            fn () => Product::where('is_available', true)->limit(500)->get(['id', 'name'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => mb_strtolower(trim($p->name))])->all()
        );

        foreach ($names as $n) {
            if (mb_strlen($n['name']) >= 3 && str_contains($needle, $n['name'])) {
                return Product::where('is_available', true)->find($n['id']);
            }
        }

        return null;
    }

    /**
     * Keyword search ("do you have a linen shirt?"): up to 3 available products whose name contains one of the meaningful
     * words (names only, so off-topic questions never match descriptions). Arabic "ال" is also tried without the prefix.
     * LIKE wildcards are escaped; the query is bounded (4 words, 3 rows).
     *
     * @return array{products: \Illuminate\Support\Collection<int, Product>, word: string}
     */
    private function searchProducts(AiStoreAssistant $assistant, string $message): array
    {
        $stop = $assistant->stopWords();
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', mb_strtolower($message)) ?? '';
        $words = collect(preg_split('/\s+/u', trim($clean)) ?: [])
            ->filter(fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, $stop, true))
            ->unique()->take(4)->values();

        if ($words->isEmpty()) {
            return ['products' => collect(), 'word' => ''];
        }

        $like = Db::like();
        $products = Product::where('is_available', true)
            ->where(function ($q) use ($words, $like) {
                foreach ($words as $w) {
                    $forms = [$w];
                    if (str_starts_with($w, 'ال') && mb_strlen($w) > 4) {
                        $forms[] = mb_substr($w, 2);
                    }
                    foreach ($forms as $form) {
                        $q->orWhere('name', $like, '%' . addcslashes($form, '%_\\') . '%');
                    }
                }
            })
            ->orderByDesc('is_featured')->orderByDesc('id')
            ->limit(3)->get(['id', 'name', 'description', 'price', 'stock_quantity']);

        return ['products' => $products, 'word' => (string) $words->first()];
    }
}
