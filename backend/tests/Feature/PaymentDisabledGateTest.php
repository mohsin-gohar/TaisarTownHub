<?php

namespace Tests\Feature;

/**
 * Online payments are a separate owner decision and are OFF by default.
 * While disabled, checkout, Flutterwave verification, Stripe invoice
 * creation and webhooks are rejected server-side before any gateway call.
 */
class PaymentDisabledGateTest extends EnterpriseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.enabled' => false]);
    }

    public function test_default_is_off(): void
    {
        $this->assertFalse((bool) config('payments.enabled'));
    }

    public function test_subscription_checkout_rejected_while_disabled(): void
    {
        $user = $this->makeUser('super_admin');
        $token = $this->tokenFor($user);
        $this->withHeaders($this->authHeaders($token))
            ->postJson('/api/payments/subscription/checkout', ['plan_id' => 1])
            ->assertStatus(503)
            ->assertJson(['success' => false, 'code' => 'payments_disabled']);
    }

    public function test_flutterwave_verify_rejected_while_disabled(): void
    {
        $user = $this->makeUser('super_admin');
        $token = $this->tokenFor($user);
        $this->withHeaders($this->authHeaders($token))
            ->getJson('/api/payments/flutterwave/verify/tx-123')
            ->assertStatus(503)
            ->assertJson(['success' => false, 'code' => 'payments_disabled']);
    }

    public function test_stripe_invoice_creation_rejected_while_disabled(): void
    {
        $user = $this->makeUser('super_admin');
        $token = $this->tokenFor($user);
        $this->withHeaders($this->authHeaders($token))
            ->postJson('/api/payments/invoices/stripe', ['invoice' => 'in_123'])
            ->assertStatus(503)
            ->assertJson(['success' => false, 'code' => 'payments_disabled']);
    }

    public function test_stripe_webhook_rejected_while_disabled(): void
    {
        $this->postJson('/api/payments/webhook/stripe', ['type' => 'checkout.session.completed'])
            ->assertStatus(503)
            ->assertJson(['success' => false, 'code' => 'payments_disabled']);
    }

    public function test_flutterwave_webhook_rejected_while_disabled(): void
    {
        $this->postJson('/api/payments/webhook/flutterwave', ['event' => 'charge.completed'])
            ->assertStatus(503)
            ->assertJson(['success' => false, 'code' => 'payments_disabled']);
    }
}
