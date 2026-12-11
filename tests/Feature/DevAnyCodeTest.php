<?php

namespace Tests\Feature;

use App\Support\EmailCodes;
use Tests\TestCase;

class DevAnyCodeTest extends TestCase
{
    public function test_any_code_shortcut_is_ignored_outside_local(): void
    {
        config(['vero.dev_any_code' => true, 'mail.mailers.resend.password' => null, 'vero.verification_delivery' => 'mail']);

        $this->assertFalse(EmailCodes::check('a@example.com', EmailCodes::VERIFY, '123456', 1));
    }
}
