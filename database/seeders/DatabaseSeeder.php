<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Demo content for the Vero clothing store.
 * Creates the five store sections (their slugs are used by the taskbar links), three home banners and sample products.
 * Images are placeholders from Unsplash: replace them from the admin panel (Products / Banners) with your own photos.
 * Safe to re-run: rows are updated by name/slug, nothing you added yourself is removed.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // The five store sections shown in the task bar (the slugs are used by the navigation links).
        $sections = [
            'youth'  => ['ملابس شبابي', 'قطع عصرية وكاجوال للشباب.', 1],
            'men'    => ['ملابس رجالي', 'من الكلاسيكي إلى الكاجوال لكل مناسبة.', 2],
            'women'  => ['ملابس حريمي', 'تشكيلة أنيقة تناسب كل إطلالة.', 3],
            'kids'   => ['ملابس أطفالي', 'ملابس مريحة وعملية للأطفال.', 4],
            'trends' => ['أحدث صيحات الموضة', 'أحدث ما وصل إلى Vero هذا الموسم.', 5],
        ];
        foreach ($sections as $slug => [$name, $description, $order]) {
            Category::updateOrCreate(['slug' => $slug], ['name' => $name, 'description' => $description, 'sort_order' => $order, 'is_active' => true]);
        }

        // Three home banners, rotated every 3 seconds on the home page.
        $banners = [
            ['title' => 'ملابس شبابي', 'subtitle' => 'إطلالات عصرية للشباب كل يوم', 'image_path' => 'https://images.unsplash.com/photo-1523398002811-999ca8dec234?auto=format&fit=crop&w=1800&q=85', 'link_url' => '/shop/youth', 'sort_order' => 1],
            ['title' => 'ملابس حريمي', 'subtitle' => 'تشكيلة أنيقة تناسب كل إطلالة', 'image_path' => 'https://images.unsplash.com/photo-1483985988355-763728e1935b?auto=format&fit=crop&w=1800&q=85', 'link_url' => '/shop/women', 'sort_order' => 2],
            ['title' => 'ملابس أطفالي', 'subtitle' => 'راحة وأناقة لأجمل لحظات الأطفال', 'image_path' => 'https://images.unsplash.com/photo-1519238263530-99bdd11df2ea?auto=format&fit=crop&w=1800&q=85', 'link_url' => '/shop/kids', 'sort_order' => 3],
        ];
        foreach ($banners as $banner) {
            Banner::updateOrCreate(['title' => $banner['title']], $banner + ['is_active' => true]);
        }

        // [section slug, name, description, price (EGP), Unsplash photo id, featured]
        $items = [
            ['youth', 'تيشيرت أوفر سايز أبيض', 'تيشيرت قطن بقصة واسعة وإطلالة كاجوال مريحة.', '349.00', 'photo-1521572163474-6864f9cf17ab', true],
            ['youth', 'هودي أسود كاجوال', 'هودي سميك ناعم الملمس بتصميم بسيط.', '799.00', 'photo-1556905055-8f358a7a47b2', true],
            ['youth', 'جينز واسع بقصة عصرية', 'بنطلون جينز بقصة واسعة يناسب الإطلالات اليومية.', '899.00', 'photo-1542272604-787c3835535d', false],
            ['youth', 'جاكيت دنيم شبابي', 'جاكيت دنيم عملي يكمّل أي إطلالة.', '1099.00', 'photo-1551028719-00167b16eac5', false],

            ['men', 'قميص رجالي أبيض كلاسيك', 'قميص أبيض بقصة كلاسيكية يناسب العمل والمناسبات.', '649.00', 'photo-1489987707025-afc232f7ea0f', true],
            ['men', 'بنطلون قماش أسود', 'بنطلون قماش بقصة مستقيمة وأناقة يومية.', '749.00', 'photo-1434389677669-e08b4cac3105', false],
            ['men', 'بدلة رجالي سوداء', 'بدلة رسمية بتفصيل أنيق للمناسبات.', '2499.00', 'photo-1617137968427-85924c800a22', true],
            ['men', 'بولو قطن أسود', 'تيشيرت بولو قطني مريح بتصميم بسيط.', '399.00', 'photo-1576566588028-4147f3842f27', false],

            ['women', 'فستان أسود أنيق', 'فستان بقصة أنيقة يناسب السهرات والمناسبات.', '1299.00', 'photo-1469334031218-e382a71b716b', true],
            ['women', 'بلوزة بيضاء ساتان', 'بلوزة ناعمة بلمسة لامعة تناسب الإطلالات الرسمية.', '599.00', 'photo-1515886657613-9f3515b0c78f', false],
            ['women', 'بنطلون واسع حريمي', 'بنطلون واسع مريح بقصة عصرية.', '699.00', 'photo-1445205170230-053b83016050', false],
            ['women', 'جاكيت بليزر حريمي', 'بليزر أنيق يضيف لمسة رسمية لأي إطلالة.', '1499.00', 'photo-1490481651871-ab68de25d43d', true],

            ['kids', 'تيشيرت أطفال قطن أبيض', 'تيشيرت قطني ناعم ومريح للاستخدام اليومي.', '199.00', 'photo-1503944583220-79d8926ad5e2', false],
            ['kids', 'طقم أطفال أسود وأبيض', 'طقم من قطعتين مريح وعملي للأطفال.', '449.00', 'photo-1519238263530-99bdd11df2ea', true],
            ['kids', 'هودي أطفال', 'هودي دافئ ومريح بتصميم بسيط.', '399.00', 'photo-1558769132-cb1aea458c5e', false],
            ['kids', 'بنطلون جينز أطفال', 'بنطلون جينز مرن ومريح للحركة.', '349.00', 'photo-1523381210434-271e8be1f52b', false],

            ['trends', 'جاكيت جلد صناعي أسود', 'جاكيت بتصميم عصري من أحدث التشكيلات.', '1899.00', 'photo-1551028719-00167b16eac5', true],
            ['trends', 'معطف أبيض عصري', 'معطف طويل بقصة حديثة لإطلالة شتوية أنيقة.', '1799.00', 'photo-1483985988355-763728e1935b', false],
            ['trends', 'كارديجان أبيض واسع', 'كارديجان واسع ناعم يناسب الطبقات.', '899.00', 'photo-1556905055-8f358a7a47b2', false],
            ['trends', 'طقم كاجوال عصري', 'طقم متناسق بلمسة عصرية من أحدث الصيحات.', '1299.00', 'photo-1441986300917-64674bd600d8', true],
        ];
        // Give every demo product three distinct photos from its own clothing section.
        // image_path is the main photo; gallery_images stores the other two photos.
        $photoPools = [
            'youth' => ['photo-1521572163474-6864f9cf17ab', 'photo-1556905055-8f358a7a47b2', 'photo-1542272604-787c3835535d', 'photo-1551028719-00167b16eac5'],
            'men' => ['photo-1489987707025-afc232f7ea0f', 'photo-1434389677669-e08b4cac3105', 'photo-1617137968427-85924c800a22', 'photo-1576566588028-4147f3842f27'],
            'women' => ['photo-1469334031218-e382a71b716b', 'photo-1515886657613-9f3515b0c78f', 'photo-1445205170230-053b83016050', 'photo-1490481651871-ab68de25d43d'],
            'kids' => ['photo-1503944583220-79d8926ad5e2', 'photo-1519238263530-99bdd11df2ea', 'photo-1558769132-cb1aea458c5e', 'photo-1523381210434-271e8be1f52b'],
            'trends' => ['photo-1551028719-00167b16eac5', 'photo-1483985988355-763728e1935b', 'photo-1556905055-8f358a7a47b2', 'photo-1441986300917-64674bd600d8'],
        ];
        $photoIndexes = array_fill_keys(array_keys($photoPools), 0);
        $photoUrl = static fn (string $id): string => 'https://images.unsplash.com/' . $id . '?auto=format&fit=crop&w=900&q=80';

        foreach ($items as [$slug, $name, $description, $price, $photo, $featured]) {
            $category = Category::where('slug', $slug)->firstOrFail();
            $pool = $photoPools[$slug] ?? [$photo, 'photo-1441986300917-64674bd600d8', 'photo-1483985988355-763728e1935b'];
            $index = $photoIndexes[$slug]++;
            // Rotate the category's photo set so each product receives three different images.
            $selectedPhotos = [$photo, $pool[($index + 1) % count($pool)], $pool[($index + 2) % count($pool)]];
            $selectedPhotos = array_values(array_unique($selectedPhotos));
            while (count($selectedPhotos) < 3) {
                foreach ($pool as $candidate) {
                    if (! in_array($candidate, $selectedPhotos, true)) $selectedPhotos[] = $candidate;
                    if (count($selectedPhotos) === 3) break;
                }
            }
            Product::updateOrCreate(['name' => $name, 'category_id' => $category->id], [
                'description' => $description, 'price' => $price,
                'image_path' => $photoUrl($selectedPhotos[0]),
                'gallery_images' => array_map($photoUrl, array_slice($selectedPhotos, 1)),
                'is_available' => true, 'is_featured' => $featured, 'stock_quantity' => null,
            ]);
        }

        // Bulk writes above may bypass model events: make sure shoppers see the new catalogue immediately.
        \App\Support\CatalogCache::flush();
    }
}
