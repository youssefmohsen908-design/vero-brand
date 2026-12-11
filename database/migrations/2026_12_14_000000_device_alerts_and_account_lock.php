<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('locked_at')->nullable();                 // set by the "lock account" link
            $t->unsignedInteger('session_version')->default(0);     // bumped to end every session of the account
        });

        // Devices an account has signed in from. A device is identified by its browser (User-Agent), not by IP.
        Schema::create('user_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('device_hash', 64);
            $t->string('description', 120);
            $t->string('ip', 45)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'device_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_devices');
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['locked_at', 'session_version']);
        });
    }
};
