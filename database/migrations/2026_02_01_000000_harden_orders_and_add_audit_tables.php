<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 20)->default('customer')->index();
        });
        DB::table('users')->where('is_admin', true)->update(['role' => 'admin']);

        // Financial records must survive deletion of a customer account.
        Schema::table('orders', function (Blueprint $t) {
            $t->dropForeign(['user_id']);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->nullable()->change();
            $t->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $t->string('idempotency_key', 64)->nullable()->unique();
            $t->decimal('subtotal', 10, 2)->default(0);
            $t->decimal('delivery_fee', 10, 2)->default(0);
            $t->timestamp('paid_at')->nullable();
            $t->boolean('stock_restored')->default(false);
            $t->index(['status', 'created_at']);
            $t->index('payment_status');
        });
        DB::table('orders')->update(['subtotal' => DB::raw('total')]);

        Schema::table('products', function (Blueprint $t) {
            // null = unlimited stock
            $t->unsignedInteger('stock_quantity')->nullable();
        });

        Schema::create('order_status_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->string('type', 20); // status | payment
            $t->string('from_value', 40)->nullable();
            $t->string('to_value', 40);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note', 500)->nullable();
            $t->timestamps();
            $t->index(['order_id', 'created_at']);
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 80)->index();
            $t->string('subject_type', 80)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('properties')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamps();
            $t->index(['subject_type', 'subject_id']);
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('order_status_histories');
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('stock_quantity'));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['status', 'created_at']);
            $t->dropIndex(['payment_status']);
            $t->dropColumn(['idempotency_key', 'subtotal', 'delivery_fee', 'paid_at', 'stock_restored']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
        // orders.user_id intentionally stays nullable / nullOnDelete: restoring cascade would re-create the data-loss bug.
    }
};
