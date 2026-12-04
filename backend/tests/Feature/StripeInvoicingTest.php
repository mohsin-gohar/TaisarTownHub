<?php

namespace Tests\Feature;

use App\Models\AgencySubscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Services\StripeInvoiceGateway;
use Illuminate\Support\Str;
use Tests\Support\FakeStripeInvoiceGateway;

/**
 * Stripe integration flows built on top of the platform billing ledger:
 *  - issuing a Stripe (Invoicing API) invoice from a pending local invoice;
 *  - hosted invoice status lookup;
 *  - invoice.paid webhook settling a locally issued invoice.
 */
class StripeInvoicingTest extends EnterpriseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Payment gate is default-off; this test exercises gateway logic with
        // payments explicitly enabled in isolation.
        config(['payments.enabled' => true]);
    }

    private function makePlan(array $attrs = []): SubscriptionPlan
    {
        return SubscriptionPlan::create(array_merge([
            'key' => 'stripe-plan-' . substr(md5(uniqid('', true)), 0, 6),
            'name' => 'Stripe Plan',
            'price' => 5000,
            'currency' => 'PKR',
            'interval' => 'month',
            'is_active' => true,
        ], $attrs));
    }

    private function makePendingInvoice(string $agencyId, SubscriptionPlan $plan, array $attrs = []): SubscriptionInvoice
    {
        return SubscriptionInvoice::create(array_merge([
            'id' => 'inv_' . bin2hex(random_bytes(6)),
            'invoice_number' => SubscriptionInvoice::nextNumber(),
            'agency_id' => $agencyId,
            'plan_id' => $plan->id,
            'amount_pkr' => 5000,
            'tax_pkr' => 0,
            'total_pkr' => 5000,
            'currency' => 'PKR',
            'status' => 'pending',
        ], $attrs));
    }

    private function stripeSignature(string $payload, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    }

    public function test_platform_admin_issues_stripe_invoice_for_pending_local_invoice(): void
    {
        $this->seedPlatformRole('super_admin');
        $admin = $this->makeUser('super_admin');
        $headers = $this->authHeaders($this->tokenFor($admin));

        $agency = $this->makeAgency();
        $plan = $this->makePlan();
        $invoice = $this->makePendingInvoice($agency->id, $plan);

        $gateway = new FakeStripeInvoiceGateway();
        $this->app->instance(StripeInvoiceGateway::class, $gateway);

        $this->postJson('/api/payments/invoices/stripe', [
            'subscription_invoice_id' => $invoice->id,
        ], $headers)
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('stripe_invoice_id', 'in_1FakeInvoiceId')
            ->assertJsonPath('hosted_invoice_url', 'https://pay.taisartownhub.test/invoices/in_1FakeInvoiceId')
            ->assertJsonPath('status', 'finalized');

        $this->assertDatabaseHas('subscription_invoices', [
            'id' => $invoice->id,
            'stripe_invoice_id' => 'in_1FakeInvoiceId',
        ]);
        $this->assertSame([$invoice->id], $gateway->issuedInvoiceIds);
    }

    public function test_stripe_invoice_issuance_rejects_checkout_mirrored_invoices(): void
    {
        $this->seedPlatformRole('super_admin');
        $admin = $this->makeUser('super_admin');
        $headers = $this->authHeaders($this->tokenFor($admin));

        $agency = $this->makeAgency();
        $plan = $this->makePlan();
        $invoice = $this->makePendingInvoice($agency->id, $plan, ['stripe_session_id' => 'cs_test_should_not_issue']);

        $gateway = new FakeStripeInvoiceGateway();
        $this->app->instance(StripeInvoiceGateway::class, $gateway);

        $this->postJson('/api/payments/invoices/stripe', [
            'subscription_invoice_id' => $invoice->id,
        ], $headers)
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertSame([], $gateway->issuedInvoiceIds);
    }

    public function test_agency_member_cannot_issue_stripe_invoices(): void
    {
        $this->seedPlatformRole('super_admin');
        $agency = $this->makeAgency();
        [$user, $agency] = $this->agencyUser(['agency.view'], 'agency_owner', $agency);

        $plan = $this->makePlan();
        $invoice = $this->makePendingInvoice($agency->id, $plan);

        $this->postJson('/api/payments/invoices/stripe', [
            'subscription_invoice_id' => $invoice->id,
        ], $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(403);
    }

    public function test_stripe_webhook_invoice_paid_settles_locally_issued_invoice(): void
    {
        $secret = 'whsec_test_secret';
        config(['services.stripe.webhook' => $secret]);

        $agency = $this->makeAgency();
        $plan = $this->makePlan();
        $invoice = $this->makePendingInvoice($agency->id, $plan, ['stripe_invoice_id' => 'in_1FakeInvoiceId']);

        $payload = json_encode([
            'id' => 'evt_test_stripe_paid',
            'type' => 'invoice.paid',
            'data' => ['object' => ['id' => 'in_1FakeInvoiceId']],
        ]);

        $this->asGuest();
        $this->call('POST', '/api/payments/webhook/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $this->stripeSignature($payload, $secret),
        ], $payload)->assertOk();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('stripe', $invoice->fresh()->payment_method);
        $this->assertDatabaseHas('agency_subscriptions', [
            'agency_id' => $agency->id,
            'status' => 'active',
        ]);
    }

    public function test_stripe_webhook_invoice_paid_is_idempotent_for_same_invoice(): void
    {
        $secret = 'whsec_test_secret';
        config(['services.stripe.webhook' => $secret]);

        $agency = $this->makeAgency();
        $plan = $this->makePlan();
        $invoice = $this->makePendingInvoice($agency->id, $plan, ['stripe_invoice_id' => 'in_1FakeInvoiceId']);

        $payload = json_encode([
            'id' => 'evt_test_stripe_paid_again',
            'type' => 'invoice.paid',
            'data' => ['object' => ['id' => 'in_1FakeInvoiceId']],
        ]);

        $this->asGuest();
        $this->call('POST', '/api/payments/webhook/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $this->stripeSignature($payload, $secret),
        ], $payload)->assertOk();
        $this->call('POST', '/api/payments/webhook/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $this->stripeSignature($payload, $secret),
        ], $payload)->assertOk();

        $this->assertSame('paid', $invoice->fresh()->status);
    }
}
