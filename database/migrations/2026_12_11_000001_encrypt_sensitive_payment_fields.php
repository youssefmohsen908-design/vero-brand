<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Encrypts two sensitive columns at rest (AES-256-CBC with APP_KEY, via the model "encrypted" casts):
 *   - payment_methods.account_number  (bank / wallet number shown at checkout)
 *   - orders.paymob_client_secret     (Paymob client secret of card orders)
 * Encrypted values are much longer than plain text, so the columns become TEXT first,
 * then every existing plain value is encrypted in place. Values already encrypted are skipped.
 */
return new class extends Migration
{
    private const FIELDS = [
        'payment_methods' => 'account_number',
        'orders' => 'paymob_client_secret',
    ];

    public function up(): void
    {
        Schema::table('payment_methods', fn (Blueprint $t) => $t->text('account_number')->nullable()->change());
        Schema::table('orders', fn (Blueprint $t) => $t->text('paymob_client_secret')->nullable()->change());

        $this->rewrite(function (string $value): string {
            return $this->isEncrypted($value) ? $value : Crypt::encryptString($value);
        });
    }

    public function down(): void
    {
        $this->rewrite(function (string $value): string {
            return $this->isEncrypted($value) ? Crypt::decryptString($value) : $value;
        });

        Schema::table('payment_methods', fn (Blueprint $t) => $t->string('account_number', 255)->nullable()->change());
        Schema::table('orders', fn (Blueprint $t) => $t->string('paymob_client_secret', 255)->nullable()->change());
    }

    /** Applies $transform to every non-empty value of the sensitive columns, in chunks. */
    private function rewrite(callable $transform): void
    {
        foreach (self::FIELDS as $table => $column) {
            DB::table($table)
                ->select(['id', $column])
                ->whereNotNull($column)
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($table, $column, $transform) {
                    foreach ($rows as $row) {
                        $value = (string) $row->{$column};
                        if ($value === '') {
                            continue;
                        }
                        DB::table($table)->where('id', $row->id)->update([$column => $transform($value)]);
                    }
                }, 'id');
        }
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
