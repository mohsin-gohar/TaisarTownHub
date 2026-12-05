<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Prove the shipped default independently of `PaymentDisabledGateTest::setUp()`
 * which explicitly disables payments. No config override is applied here.
 */
class PaymentDefaultConfigurationTest extends TestCase
{
    public function test_payments_are_disabled_by_default(): void
    {
        $this->assertFalse((bool) config('payments.enabled'), 'Payments must default to disabled.');
    }

    public function test_disabled_state_can_be_explicitly_enabled_in_isolation(): void
    {
        config(['payments.enabled' => true]);
        $this->assertTrue((bool) config('payments.enabled'));
        config(['payments.enabled' => false]);
        $this->assertFalse((bool) config('payments.enabled'));
    }
}
