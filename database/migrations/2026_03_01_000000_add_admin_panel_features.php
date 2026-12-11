<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Images may now be an uploaded file (relative path) or an external https link,
        // so the column has to hold more than 255 characters.
        Schema::table('banners', fn (Blueprint $t) => $t->text('image_path')->change());
        Schema::table('products', fn (Blueprint $t) => $t->text('image_path')->nullable()->change());

        // Payment methods are now editable from the admin panel.
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();          // cod | iban | instapay | wallet | paypal
            $t->boolean('is_enabled')->default(true);
            $t->string('account_name', 150)->nullable();
            $t->string('account_number', 255)->nullable(); // IBAN / InstaPay address / wallet number / PayPal email
            $t->text('instructions')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });

        $now = now();
        foreach (['cod', 'iban', 'instapay', 'wallet', 'paypal'] as $i => $code) {
            DB::table('payment_methods')->insert([
                'code' => $code,
                'is_enabled' => true,
                'sort_order' => $i,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Admin replies to customer complaints.
        Schema::table('complaints', function (Blueprint $t) {
            $t->text('admin_reply')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $t) {
            $t->dropConstrainedForeignId('replied_by');
            $t->dropIndex(['status']);
            $t->dropColumn(['admin_reply', 'replied_at']);
        });
        Schema::dropIfExists('payment_methods');
    }
};
