<?php

namespace App\Services;

use App\Models\SubscriptionInvoice;
use RuntimeException;

/**
 * Stripe invoicing gateway for platform-managed billing (agency promotion
 * fees / subscription invoices issued out-of-band of a subscription checkout).
 *
 * Financial rules mirrored here (same policy as the rest of the ledger):
 *  - amounts are integer minor units end-to-end (local major PKR -> *100 paisa);
 *  - never touch property-sale funds (all money here is platform billing only).
 */
class StripeInvoiceGateway
{
    public function __construct(private readonly string $secret)
    {
    }

    public static function fromConfig(): self
    {
        return new self((string) config('services.stripe.secret'));
    }

    public function configured(): bool
    {
        return $this->secret !== '';
    }

    /**
     * Issue (create + finalize) a Stripe invoice for a pending local billing
     * invoice, return hosted invoice url + stripe invoice id.
     */
    public function issue(SubscriptionInvoice $invoice): array
    {
        if ($this->secret === '') {
            throw new RuntimeException('Stripe is not configured.');
        }

        $stripe = new \Stripe\StripeClient($this->secret);

        /** @var \App\Models\Agency $agency */
        $agency = $invoice->agency;
        $customerId = $agency?->stripe_customer_id;
        if ($customerId === null) {
            /** @var \Stripe\Customer $customer */
            $customer = $stripe->customers->create([
                'name' => (string) ($agency?->name ?? 'TaisarTownHub agency'),
                'email' => $agency?->email ?: null,
                'metadata' => ['agency_id' => (string) $invoice->agency_id],
            ]);
            $agency->forceFill(['stripe_customer_id' => (string) $customer->id])->save();
            $customerId = (string) $customer->id;
        }

        /** @var \App\Models\SubscriptionPlan $plan */
        $plan = $invoice->plan;
        $product = null;
        if ($plan?->stripe_product_id) {
            /** @var \Stripe\Product $p */
            $product = $stripe->products->retrieve((string) $plan->stripe_product_id);
        } else {
            /** @var \Stripe\Product $p */
            $product = $stripe->products->create([
                'name' => 'TaisarTownHub ' . (string) ($plan?->name ?? 'Agency Billing'),
            ]);
            if ($plan) {
                $plan->forceFill(['stripe_product_id' => (string) $product->id])->save();
            }
        }

        $minorUnits = ((int) $invoice->total_pkr) * 100;
        $currency = strtoupper((string) $invoice->currency);

        $price = $stripe->prices->create([
            'product' => $product->id,
            'currency' => $currency,
            'unit_amount' => $minorUnits,
            'recurring' => ['interval' => (string) ($plan?->interval ?? 'month')],
        ]);

        $stripeInvoice = $stripe->invoices->create([
            'customer' => $customerId,
            'currency' => $currency,
            'collection_method' => 'send_invoice',
            'auto_advance' => false,
            'description' => 'TaisarTownHub ' . $invoice->invoice_number,
            'metadata' => [
                'local_invoice_id' => (string) $invoice->id,
                'agency_id' => (string) $invoice->agency_id,
                'invoice_number' => (string) $invoice->invoice_number,
            ],
        ]);

        $stripe->invoiceItems->create([
            'invoice' => (string) $stripeInvoice->id,
            'customer' => $customerId,
            'quantity' => 1,
            'unit_amount' => $minorUnits,
            'price' => (string) $price->id,
            'description' => 'TaisarTownHub ' . $invoice->invoice_number,
        ]);

        $finalized = $stripe->invoices->finalizeInvoice((string) $stripeInvoice->id, [], [
            'idempotency_key' => 'tth_invoice_finalize_' . $invoice->id,
        ]);

        return [
            'invoice_id' => (string) $finalized->id,
            'hosted_invoice_url' => (string) ($finalized->hosted_invoice_url ?? ''),
            'status' => (string) $finalized->status,
        ];
    }

    public function hostedUrl(string $stripeInvoiceId): ?string
    {
        if ($this->secret === '' || $stripeInvoiceId === '') {
            return null;
        }

        $stripe = new \Stripe\StripeClient($this->secret);
        $invoice = $stripe->invoices->retrieve($stripeInvoiceId);

        return isset($invoice->hosted_invoice_url) ? (string) $invoice->hosted_invoice_url : null;
    }
}
