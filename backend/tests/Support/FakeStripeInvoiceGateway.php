<?php

namespace Tests\Support;

use App\Models\SubscriptionInvoice;
use App\Services\StripeInvoiceGateway;

class FakeStripeInvoiceGateway extends StripeInvoiceGateway
{
    /** @var array<int, string> */
    public array $issuedInvoiceIds = [];

    public function __construct()
    {
        parent::__construct('sk_test_fake_gateway');
    }

    public function configured(): bool
    {
        return true;
    }

    public function issue(SubscriptionInvoice $invoice): array
    {
        $this->issuedInvoiceIds[] = (string) $invoice->id;

        return [
            'invoice_id' => 'in_1FakeInvoiceId',
            'hosted_invoice_url' => 'https://pay.taisartownhub.test/invoices/in_1FakeInvoiceId',
            'status' => 'finalized',
        ];
    }

    public function hostedUrl(string $stripeInvoiceId): ?string
    {
        return $stripeInvoiceId === 'in_1FakeInvoiceId'
            ? 'https://pay.taisartownhub.test/invoices/in_1FakeInvoiceId'
            : null;
    }
}
