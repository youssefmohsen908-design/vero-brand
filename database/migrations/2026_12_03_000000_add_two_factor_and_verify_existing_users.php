<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
        });

        // Accounts that existed before email verification was introduced keep working.
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);

        // PayPal has no payment gateway behind it: customers could pick it and not be able to pay.
        DB::table('payment_methods')->where('code', 'paypal')->update(['is_enabled' => false]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
        });
    }
};
