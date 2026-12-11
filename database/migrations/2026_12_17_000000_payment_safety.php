<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('gateway_started_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->unsignedBigInteger('refunded_cents')->default(0);
            $table->boolean('payment_needs_review')->default(false);
            $table->unique('stripe_payment_intent');
            $table->unique('paymob_order_id');
        });
        Schema::create('stripe_refund_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->unsignedBigInteger('delta_cents');
            $table->timestamp('created_at')->index();
        });
        Schema::create('stripe_refund_totals', function (Blueprint $table) {
            $table->string('intent', 120)->primary();
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedBigInteger('refunded_cents');
            $table->timestamp('observed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_refund_totals');
        Schema::dropIfExists('stripe_refund_entries');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['stripe_payment_intent']);
            $table->dropUnique(['paymob_order_id']);
            $table->dropColumn(['gateway_started_at', 'refunded_at', 'refunded_cents', 'payment_needs_review']);
        });
    }
};
