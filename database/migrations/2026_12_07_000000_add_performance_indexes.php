<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for every hot query (shop listing, home page, profile orders, admin lists).
 * PostgreSQL does not index foreign keys automatically, so those are added here as well.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->index(['is_available', 'category_id', 'created_at'], 'products_listing_idx');
            $t->index(['is_available', 'is_featured', 'created_at'], 'products_featured_idx');
            $t->index(['is_available', 'price'], 'products_price_idx');
            $t->index('category_id', 'products_category_idx');
        });

        Schema::table('categories', fn (Blueprint $t) => $t->index(['is_active', 'sort_order'], 'categories_active_idx'));
        Schema::table('banners', fn (Blueprint $t) => $t->index(['is_active', 'sort_order'], 'banners_active_idx'));

        Schema::table('orders', function (Blueprint $t) {
            $t->index(['user_id', 'created_at'], 'orders_user_idx');
            $t->index('created_at', 'orders_created_idx');
        });

        Schema::table('order_items', function (Blueprint $t) {
            $t->index('order_id', 'order_items_order_idx');
            $t->index('product_id', 'order_items_product_idx');
        });

        Schema::table('complaints', function (Blueprint $t) {
            $t->index(['user_id', 'created_at'], 'complaints_user_idx');
            $t->index('replied_by', 'complaints_replied_by_idx');
        });
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $t) {
            $t->dropIndex('complaints_user_idx');
            $t->dropIndex('complaints_replied_by_idx');
        });
        Schema::table('order_items', function (Blueprint $t) {
            $t->dropIndex('order_items_order_idx');
            $t->dropIndex('order_items_product_idx');
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex('orders_user_idx');
            $t->dropIndex('orders_created_idx');
        });
        Schema::table('banners', fn (Blueprint $t) => $t->dropIndex('banners_active_idx'));
        Schema::table('categories', fn (Blueprint $t) => $t->dropIndex('categories_active_idx'));
        Schema::table('products', function (Blueprint $t) {
            $t->dropIndex('products_listing_idx');
            $t->dropIndex('products_featured_idx');
            $t->dropIndex('products_price_idx');
            $t->dropIndex('products_category_idx');
        });
    }
};
