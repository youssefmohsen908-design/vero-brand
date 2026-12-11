<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->string('paymob_order_id', 40)->nullable();
            $t->string('paymob_client_secret', 255)->nullable();
            $t->string('paymob_transaction_id', 40)->nullable();
            $t->timestamp('paymob_intention_at')->nullable();
            $t->unsignedSmallInteger('payment_attempts')->default(0);
            $t->index('paymob_order_id');
            // A gateway transaction can settle one order only (guards against replayed/forged duplicates).
            $t->unique('paymob_transaction_id');
            // Used by the "cancel unpaid card orders" job.
            $t->index(['payment_method', 'payment_status', 'created_at'], 'orders_card_expiry_idx');
        });

        if (! DB::table('payment_methods')->where('code', 'card')->exists()) {
            DB::table('payment_methods')->insert([
                'code' => 'card',
                'is_enabled' => true, // only shown at checkout once PAYMOB_* keys are configured
                'sort_order' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('payment_methods')->where('code', 'card')->delete();

        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex('orders_card_expiry_idx');
            $t->dropUnique(['paymob_transaction_id']);
            $t->dropIndex(['paymob_order_id']);
            $t->dropColumn(['paymob_order_id', 'paymob_client_secret', 'paymob_transaction_id', 'paymob_intention_at', 'payment_attempts']);
        });
    }
};
