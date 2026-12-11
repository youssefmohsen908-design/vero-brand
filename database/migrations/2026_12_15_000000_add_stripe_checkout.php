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
            $t->string('stripe_session_id', 120)->nullable()->unique();
            $t->string('stripe_payment_intent', 120)->nullable();
        });

        if (! DB::table('payment_methods')->where('code', 'stripe')->exists()) {
            DB::table('payment_methods')->insert([
                'code' => 'stripe',
                'is_enabled' => true, // only shown at checkout once STRIPE_* keys are configured
                'sort_order' => 4,    // above the local Paymob option
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('payment_methods')->where('code', 'stripe')->delete();
        Schema::table('orders', function (Blueprint $t) {
            $t->dropColumn(['stripe_session_id', 'stripe_payment_intent']);
        });
    }
};
