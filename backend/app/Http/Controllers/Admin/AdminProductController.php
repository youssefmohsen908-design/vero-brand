<?php

namespace App\Http\Controllers\Admin;

use App\Support\Db as QueryDb;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProductFlagsRequest;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use Throwable;

class AdminProductController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%' . addcslashes($q, '%_\\') . '%';

        $products = Product::with('category')
            ->when($q !== '', fn ($w) => $w->where('name', QueryDb::like(), $like))
            ->when($request->integer('category'), fn ($w, $id) => $w->where('category_id', $id))
            ->when($request->query('state') === 'hidden', fn ($w) => $w->where('is_available', false))
            ->when($request->query('state') === 'visible', fn ($w) => $w->where('is_available', true))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'product' => new Product(['is_available' => true, 'is_featured' => false]),
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->persist($request, null);

        return redirect()->route('admin.products.index')->with('success', __('admin.msg_product_added'));
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', [
            'product' => $product,
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->persist($request, $product);

        return redirect()->route('admin.products.index')->with('success', __('admin.msg_product_saved'));
    }

    /** Quick availability / featured toggle from the product list. */
    public function flags(UpdateProductFlagsRequest $request, Product $product): RedirectResponse
    {
        $before = $product->only(['is_available', 'is_featured']);
        $product->update($request->validated());
        ActivityLog::record('product.flags_updated', $product, ['before' => $before, 'after' => $request->validated()]);

        return back()->with('success', __('messages.product_updated'));
    }

    public function destroy(Product $product): RedirectResponse
    {
        $paths = DB::transaction(function () use ($product) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            ActivityLog::record('product.deleted', $locked, ['name' => $locked->name]);
            $paths = [$locked->image_path, ...($locked->gallery_images ?? [])];
            $locked->delete();

            return $paths;
        });
        foreach ($paths as $path) {
            Media::delete($path);
        }

        return redirect()->route('admin.products.index')->with('success', __('admin.msg_product_deleted'));
    }

    private function persist(Request $request, ?Product $product): void
    {
        $data = $this->validated($request);
        $variants = $this->variantRows($data['variants'] ?? []);
        $syncVariants = $request->boolean('replace_variants') || array_key_exists('variants', $data);
        $remove = $data['remove_gallery'] ?? [];
        $data['available_colors'] = $this->colors($request);
        unset($data['variants'], $data['remove_gallery']);
        $uploaded = [];
        try {
            $oldPaths = DB::transaction(function () use ($request, $product, $data, $variants, $syncVariants, $remove, &$uploaded) {
                $locked = $product ? Product::whereKey($product->id)->lockForUpdate()->firstOrFail() : new Product;
                $existingIds = $locked->exists ? $locked->variants()->pluck('id')->all() : [];
                foreach ($variants as $row) {
                    if ($row['id'] !== null && ! in_array($row['id'], $existingIds, true)) {
                        throw ValidationException::withMessages(['variants' => __('admin.variant_invalid')]);
                    }
                }
                $oldMain = $locked->image_path;
                $oldGallery = $locked->gallery_images ?? [];
                $gallery = array_values(array_filter($oldGallery, fn ($path) => ! in_array(hash('sha256', $path), $remove, true)));
                $galleryUploads = array_filter($request->file('gallery_images', []) ?? []);
                if (count($gallery) + count($galleryUploads) > 10) {
                    throw ValidationException::withMessages(['gallery_images' => __('admin.gallery_limit')]);
                }
                $main = Media::resolve($request, $oldMain, 'products', deleteCurrent: false);
                if ($request->hasFile('image')) {
                    $uploaded[] = $main;
                }
                foreach ($galleryUploads as $file) {
                    try {
                        $gallery[] = $uploaded[] = Media::storeGalleryImage($file, 'products/gallery');
                    } catch (Throwable $e) {
                        report($e);
                        throw ValidationException::withMessages(['gallery_images' => __('admin.msg_upload_failed')]);
                    }
                }
                $action = $locked->exists ? 'product.updated' : 'product.created';
                $locked->fill($data + ['image_path' => $main, 'gallery_images' => $gallery])->save();
                if ($syncVariants) {
                    $keep = [];
                    foreach ($variants as $row) {
                        $id = $row['id'];
                        unset($row['id']);
                        $variant = $id === null ? $locked->variants()->create($row) : $locked->variants()->findOrFail($id);
                        if ($id !== null) {
                            $variant->update($row);
                        }
                        $keep[] = $variant->id;
                    }
                    $locked->variants()->whereNotIn('id', $keep)->delete();
                }
                ActivityLog::record($action, $locked, ['name' => $locked->name, 'price' => $locked->price]);

                return array_diff(array_filter([$oldMain, ...$oldGallery]), array_filter([$main, ...$gallery]));
            });
        } catch (Throwable $e) {
            foreach ($uploaded as $path) {
                Media::delete($path);
            }
            throw $e;
        }
        foreach ($oldPaths as $path) {
            Media::delete($path);
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'stock_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'image' => Media::RULES_FILE,
            'image_url' => Media::RULES_URL,
            'gallery_images' => ['nullable', 'array', 'max:10'],
            'gallery_images.*' => ['required', ...array_diff(Media::RULES_FILE, ['nullable'])],
            'remove_gallery' => ['nullable', 'array', 'max:10'],
            'remove_gallery.*' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'available_colors' => ['nullable', 'string', 'max:500'],
            'variants' => ['array', 'max:100'],
            'variants.*' => ['required', 'array:id,size,color,stock,available'],
            'variants.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'variants.*.size' => ['nullable', 'string', 'max:20'],
            'variants.*.color' => ['nullable', 'string', 'max:40'],
            'variants.*.stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.available' => ['nullable', 'boolean'],
        ]);

        unset($data['image'], $data['image_url'], $data['gallery_images'], $data['available_colors']);
        $data['is_available'] = $request->boolean('is_available');
        $data['is_featured'] = $request->boolean('is_featured');
        $data['stock_quantity'] = $data['stock_quantity'] ?? null;

        return $data;
    }

    private function variantRows(array $inputs): array
    {
        $rows = [];
        foreach ($inputs as $row) {
            $size = trim((string) ($row['size'] ?? ''));
            $color = trim((string) ($row['color'] ?? ''));
            if ($size === '' && $color === '') {
                if (isset($row['id']) || isset($row['stock'])) {
                    throw ValidationException::withMessages(['variants' => __('admin.variant_invalid')]);
                }
                continue;
            }
            $signature = serialize([mb_strtolower($size), mb_strtolower($color)]);
            if (isset($rows[$signature])) {
                throw ValidationException::withMessages(['variants' => __('admin.variant_duplicate')]);
            }
            $rows[$signature] = [
                'id' => isset($row['id']) ? (int) $row['id'] : null,
                'size' => $size !== '' ? $size : null,
                'color' => $color !== '' ? $color : null,
                'stock_quantity' => $row['stock'] ?? null,
                'is_available' => ! empty($row['available']),
            ];
        }

        return array_values($rows);
    }

    private function colors(Request $request): array
    {
        $raw = (string) $request->input('available_colors', 'white,black,brown');
        $colors = array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)), fn ($color) => $color !== '')));
        if (count($colors) > 12 || array_filter($colors, fn ($color) => mb_strlen($color) > 40)) {
            throw ValidationException::withMessages(['available_colors' => __('admin.colors_invalid')]);
        }

        return $colors;
    }
}
