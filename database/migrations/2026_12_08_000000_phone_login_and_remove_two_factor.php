<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Login is now name + phone + password (no email, no email verification, no two-factor).
 * - phone numbers are normalised and made unique,
 * - email becomes optional (kept only for old accounts),
 * - the two-factor columns are dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Normalise existing phone numbers and make sure no two accounts share one.
        $seen = [];
        $dupes = [];
        foreach (DB::table('users')->select('id', 'phone')->orderBy('id')->get() as $row) {
            $normalized = Phone::normalize($row->phone);
            if ($normalized === '' || ! preg_match('/^\+?[0-9]{8,15}$/', $normalized)) {
                DB::table('users')->where('id', $row->id)->update(['phone' => null]); // cannot log in until staff set a phone
                continue;
            }
            if (isset($seen[$normalized])) {
                $dupes[] = "{$normalized} (users #{$seen[$normalized]} and #{$row->id})";
                continue;
            }
            $seen[$normalized] = $row->id;
            DB::table('users')->where('id', $row->id)->update(['phone' => $normalized]);
        }
        if ($dupes !== []) {
            throw new RuntimeException('Two accounts share the same phone number; fix them, then run the migration again: ' . implode(', ', $dupes));
        }

        // 2) Schema changes.
        Schema::table('users', function (Blueprint $t) {
            $t->string('email')->nullable()->change();
            $t->unique('phone', 'users_phone_unique');
        });

        foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique('users_phone_unique');
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->unsignedBigInteger('two_factor_last_step')->nullable();
        });
    }
};
