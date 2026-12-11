<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Product search uses ILIKE '%text%', which cannot use a normal index. Trigram (pg_trgm) GIN indexes make it fast
 * even with hundreds of thousands of products. PostgreSQL only; if the extension cannot be created
 * (restricted database user) the migration is skipped and search still works, just without the speed-up.
 */
return new class extends Migration {
    // CREATE EXTENSION may fail; a failed statement must not abort the whole migration transaction.
    public $withinTransaction = false;

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        try {
            DB::unprepared('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::unprepared('CREATE INDEX IF NOT EXISTS products_name_trgm_idx ON products USING gin (name gin_trgm_ops)');
            DB::unprepared('CREATE INDEX IF NOT EXISTS products_description_trgm_idx ON products USING gin (description gin_trgm_ops)');
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared('DROP INDEX IF EXISTS products_name_trgm_idx');
            DB::unprepared('DROP INDEX IF EXISTS products_description_trgm_idx');
        }
    }
};
