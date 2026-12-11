<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('gallery_images')->nullable();
            $table->json('available_colors')->nullable();
        });
        // Existing products get the requested default color choices without overwriting later admin edits.
        DB::table('products')->whereNull('available_colors')->update(['available_colors' => json_encode(['white', 'black', 'brown'])]);
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('selected_color', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('selected_color'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['gallery_images', 'available_colors']));
    }
};
