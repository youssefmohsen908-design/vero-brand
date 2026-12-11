<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per gateway (transaction, outcome). The unique key makes a replayed callback a no-op.
        Schema::create('gateway_events', function (Blueprint $t) {
            $t->id();
            $t->string('event_key', 120)->unique();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 20);
            $t->timestamp('created_at')->useCurrent();
        });

        // Every email attempt: sent, failed (with the error) or skipped (no credentials yet).
        Schema::create('email_logs', function (Blueprint $t) {
            $t->id();
            $t->string('mailer', 20);
            $t->string('recipient', 190);
            $t->string('mailable', 80);
            $t->string('status', 10)->index();
            $t->text('error')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('gateway_events');
    }
};
