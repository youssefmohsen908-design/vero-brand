<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('email_verified_locally')->default(false));
        Schema::table('email_codes', fn (Blueprint $table) => $table->unsignedInteger('session_version')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('email_verified_locally'));
        Schema::table('email_codes', fn (Blueprint $table) => $table->dropColumn('session_version'));
    }
};
