<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per sellable combination of size and colour, with its own stock (null = not tracked / unlimited).
        Schema::create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('size', 20)->nullable();
            $t->string('color', 40)->nullable();
            $t->unsignedInteger('stock_quantity')->nullable();
            $t->boolean('is_available')->default(true);
            $t->timestamps();
            $t->index(['product_id', 'is_available']);
        });

        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('type', 10);                       // percent | fixed
            $t->decimal('value', 10, 2);
            $t->decimal('min_subtotal', 10, 2)->nullable();
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedInteger('used_count')->default(0);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->decimal('discount_amount', 10, 2)->default(0);
            $t->string('coupon_code', 40)->nullable();
        });

        Schema::table('order_items', function (Blueprint $t) {
            $t->string('selected_size', 20)->nullable();
            $t->unsignedBigInteger('variant_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $t) {
            $t->dropColumn(['selected_size', 'variant_id']);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->dropColumn(['discount_amount', 'coupon_code']);
        });
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('product_variants');
    }
};
