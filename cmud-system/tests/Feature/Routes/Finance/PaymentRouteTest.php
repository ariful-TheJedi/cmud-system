<?php

namespace Tests\Feature\Routes\Finance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_payment_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/finance/payments')->assertUnauthorized();
    }
}
