<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $extra = []): Product
    {
        $category = Category::create(['name' => 'Tops', 'slug' => 'tops']);

        return Product::create($extra + ['category_id' => $category->id, 'name' => 'Original', 'price' => 99, 'stock_quantity' => 3,
            'is_available' => true, 'available_colors' => ['black', 'white']]);
    }

    public function test_colour_only_lines_remain_separate_and_share_stock(): void
    {
        $p = $this->product();
        foreach (['black', 'white'] as $color) {
            $this->post(route('cart.add'), ['product_id' => $p->id, 'color' => $color])->assertSessionHasNoErrors();
        }
        $this->assertSame(['black', 'white'], array_values(array_column(session('cart'), 'color')));
        $this->post(route('cart.add'), ['product_id' => $p->id, 'color' => 'white', 'quantity' => 2])->assertSessionHasErrors('quantity');
        $line = \App\Support\Cart::key($p->id, null, 'black');
        $this->patch(route('cart.update', $line), ['quantity' => 3])->assertSessionHasErrors('quantity');
        $this->delete(route('cart.remove', $line))->assertRedirect();
        $this->assertSame(['white'], array_values(array_column(session('cart'), 'color')));
    }

    public function test_options_are_validated_before_touching_product_or_media(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/original.jpg', 'old');
        $p = $this->product(['image_path' => 'products/original.jpg']);
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAsVerifiedStaff($admin)->put(route('admin.products.update', $p), [
            'category_id' => $p->category_id, 'name' => 'New', 'price' => 12, 'remove_image' => true,
            'variants' => [['size' => 'M', 'color' => 'Black'], ['size' => 'm', 'color' => 'black']],
        ])->assertSessionHasErrors('variants');
        $this->assertSame('Original', $p->fresh()->name);
        $this->assertSame(0, $p->variants()->count());
        Storage::disk('public')->assertExists('products/original.jpg');
    }

    public function test_gallery_refuses_an_extra_image_and_can_replace_selected_image(): void
    {
        Storage::fake('public');
        $paths = array_map(fn ($i) => "products/gallery/{$i}.jpg", range(1, 10));
        foreach ($paths as $path) {
            Storage::disk('public')->put($path, 'old');
        }
        $p = $this->product(['gallery_images' => $paths]);
        $base = ['category_id' => $p->category_id, 'name' => $p->name, 'price' => $p->price];
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAsVerifiedStaff($admin)->put(route('admin.products.update', $p), $base + [
            'gallery_images' => [UploadedFile::fake()->image('extra.jpg')],
        ])->assertSessionHasErrors('gallery_images');
        $this->assertCount(10, Storage::disk('public')->allFiles('products/gallery'));
        $this->assertSame($paths, $p->fresh()->gallery_images);

        $this->put(route('admin.products.update', $p), $base + [
            'gallery_images' => [UploadedFile::fake()->image('replacement.jpg')],
            'remove_gallery' => [hash('sha256', $paths[0])],
        ])->assertSessionHasNoErrors();
        $this->assertCount(10, $p->fresh()->gallery_images);
        Storage::disk('public')->assertMissing($paths[0]);
        Storage::disk('public')->assertExists($p->fresh()->gallery_images[9]);
    }
}
