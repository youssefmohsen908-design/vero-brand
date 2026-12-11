<?php

namespace Tests\Feature;

use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SensitiveFieldEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_account_number_is_encrypted_at_rest(): void
    {
        $method = PaymentMethod::updateOrCreate(
            ['code' => 'wallet'],
            ['is_enabled' => false, 'account_number' => '01000000000', 'sort_order' => 90]
        );

        $raw = DB::table('payment_methods')->where('id', $method->id)->value('account_number');

        $this->assertNotSame('01000000000', $raw);
        $this->assertSame('01000000000', $method->fresh()->account_number);
    }
}
