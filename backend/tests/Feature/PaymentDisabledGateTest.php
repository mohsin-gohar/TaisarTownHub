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

    public function test_stripe_status_does_not_call_external_gateway_while_disabled(): void
    {
        [$user, $agency] = $this->agencyUser(['agency.subscribe']);

        $plan = \App\Models\SubscriptionPlan::create([
            'key' => 'stripe-status-plan',
            'name' => 'Stripe Status Plan',
            'price' => 5000,
            'currency' => 'PKR',
            'interval' => 'month',
            'is_active' => true,
        ]);

        $invoice = \App\Models\SubscriptionInvoice::create([
            'id' => 'inv_stripe_status_test',
            'invoice_number' => 'INV-STATUS-1',
            'agency_id' => $agency->id,
            'plan_id' => $plan->id,
            'amount_pkr' => 5000,
            'tax_pkr' => 0,
            'total_pkr' => 5000,
            'currency' => 'PKR',
            'status' => 'pending',
            'stripe_invoice_id' => 'in_should_not_be_called',
        ]);

        $gateway = \Mockery::mock(\App\Services\StripeInvoiceGateway::class);
        $gateway->shouldNotReceive('hostedUrl');
        $this->app->instance(\App\Services\StripeInvoiceGateway::class, $gateway);

        $token = $this->tokenFor($user);
        $this->withHeaders($this->authHeaders($token))
            ->getJson('/api/payments/invoices/stripe/' . $invoice->id)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $invoice->id)
            ->assertJsonPath('data.hosted_invoice_url', null);
    }
}
