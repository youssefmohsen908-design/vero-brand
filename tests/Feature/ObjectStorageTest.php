<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Support\Media;
use App\Support\Receipts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The same code must work on local volumes and on object storage. "s3-public" / "s3-private" are faked
 * here (Storage::fake swaps in an in-memory-like local disk), so no real bucket is needed to run the suite.
 */
class ObjectStorageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::factory()->create(['is_admin' => true]);
        $u->forceFill(['role' => 'admin'])->save();

        return $u;
    }

    public function test_media_url_uses_the_cdn_when_object_storage_is_configured(): void
    {
        config([
            'vero.media_disk' => 's3-public',
            'filesystems.disks.s3-public.driver' => 's3',
            'filesystems.disks.s3-public.url' => 'https://cdn.example.com',
            'filesystems.disks.s3-public.bucket' => 'test-bucket',
            'filesystems.disks.s3-public.key' => 'test',
            'filesystems.disks.s3-public.secret' => 'test',
        ]);
        $this->assertFalse(Media::isLocal());
        $this->assertSame('https://cdn.example.com/products/a.jpg', Media::url('products/a.jpg'));
        $this->assertSame('https://x.test/a.jpg', Media::url('https://x.test/a.jpg'));
        $this->assertNull(Media::url(null));
    }

    public function test_media_url_stays_on_the_local_storage_path_by_default(): void
    {
        $this->assertTrue(Media::isLocal());
        $this->assertStringEndsWith('/storage/products/a.jpg', Media::url('products/a.jpg'));
    }

    public function test_uploaded_image_is_reencoded_and_written_to_the_media_disk(): void
    {
        config(['vero.media_disk' => 'public']);
        Storage::fake('public');
        $cat = \App\Models\Category::create(['name' => 'Men', 'slug' => 'men', 'sort_order' => 1, 'is_active' => true]);

        $this->actingAsVerifiedStaff($this->admin())->post(route('admin.products.store'), [
            'category_id' => $cat->id, 'name' => 'Shirt', 'price' => 10, 'is_available' => 1,
            'image' => UploadedFile::fake()->image('shirt.png', 200, 200),
        ])->assertSessionHasNoErrors();

        $path = \App\Models\Product::firstWhere('name', 'Shirt')->image_path;
        $this->assertMatchesRegularExpression('#^products/[A-Za-z0-9]{40}\.png$#', $path);   // random name, never the client's file name
        Storage::disk('public')->assertExists($path);
        $this->assertSame('image/png', Storage::disk('public')->mimeType($path));
    }

    public function test_receipts_go_to_the_configured_private_disk_and_are_streamed_to_staff_only(): void
    {
        config(['vero.receipts_disk' => 'private']);
        Storage::fake('private');

        $key = Receipts::store(UploadedFile::fake()->image('r.png'));
        $this->assertStringStartsWith('receipts/', $key);
        Storage::disk('private')->assertExists($key);

        $order = Order::create([
            'user_id' => User::factory()->create()->id, 'order_number' => 'VR-TEST-1', 'customer_name' => 'T', 'phone' => '0100000000',
            'address' => 'A', 'payment_method' => 'iban', 'total' => 10, 'status' => 'pending', 'payment_status' => 'awaiting_review',
            'receipt_path' => $key,
        ]);

        $this->get(route('admin.orders.receipt', $order))->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get(route('admin.orders.receipt', $order))->assertForbidden();

        $res = $this->actingAsVerifiedStaff($this->admin())->get(route('admin.orders.receipt', $order))->assertOk();
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString("default-src 'none'", (string) $res->headers->get('Content-Security-Policy'));
    }

    public function test_storage_migrate_copies_files_and_is_safe_to_rerun(): void
    {
        Storage::fake('public');
        Storage::fake('s3-public');
        Storage::fake('private');
        Storage::fake('s3-private');
        config(['vero.media_disk' => 's3-public', 'vero.receipts_disk' => 's3-private']);

        Storage::disk('public')->put('products/a.jpg', 'AAA');
        Storage::disk('private')->put('receipts/r1.pdf', 'RRR');

        $this->artisan('vero:storage-migrate')->assertSuccessful();
        Storage::disk('s3-public')->assertExists('products/a.jpg');
        Storage::disk('s3-private')->assertExists('receipts/r1.pdf');
        Storage::disk('public')->assertExists('products/a.jpg');            // source kept unless --delete-source

        $this->artisan('vero:storage-migrate --delete-source')->assertSuccessful();
        Storage::disk('public')->assertMissing('products/a.jpg');
        Storage::disk('private')->assertMissing('receipts/r1.pdf');
        $this->assertSame('AAA', Storage::disk('s3-public')->get('products/a.jpg'));
    }

    public function test_storage_migrate_does_nothing_while_disks_are_still_local(): void
    {
        Storage::fake('public');
        Storage::fake('private');
        Storage::disk('public')->put('products/a.jpg', 'AAA');

        $this->artisan('vero:storage-migrate')->assertSuccessful();
        Storage::disk('public')->assertExists('products/a.jpg');
    }
}
