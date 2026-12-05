<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Transaction;
use Illuminate\Support\Str;

/**
 * Finance state machine + tenancy: forward transitions, one-step-back only,
 * Completed gating, terminal read-only, voiding, payments ledger, scoping.
 */
class FinanceLifecycleTest extends EnterpriseTestCase
{
    private function financePermissions(): array
    {
        return [
            'finance.view', 'view_transactions', 'finance.create_transaction',
            'create_transactions', 'finance.update_transaction', 'update_transactions',
            'finance.manage_payments', 'manage_payments', 'finance.view_commissions',
            'view_commissions', 'void_transactions', 'manage_deals',
        ];
    }

    private function createDeal($user, array $overrides = []): array
    {
        $payload = array_merge([
            'propertyTitle' => 'Finance Test Plot',
            'sellerName' => 'Seller Khan',
            'buyerName' => 'Buyer Ali',
            'agreementAmountPKR' => 10000000,
            'advancePaymentPKR' => 2500000,
            'commissionAmountPKR' => 200000,
            'transactionType' => 'Sale',
        ], $overrides);

        return $this->postJson('/api/agency/transactions', $payload, $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(201)
            ->json('transaction');
    }

    private function patchStatus($user, string $id, string $status)
    {
        return $this->patchJson(
            "/api/agency/transactions/{$id}",
            ['dealStatus' => $status],
            $this->authHeaders($this->tokenFor($user))
        );
    }

    public function test_deal_can_move_forward_through_the_whole_pipeline(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user);

        $this->assertEquals('Draft', $deal['dealStatus']);
        $this->assertEquals(2500000, $deal['advancePaymentPKR']);
        $this->assertEquals(7500000, $deal['remainingBalancePKR']);
        $this->assertStringStartsWith('TXN-' . now()->format('Y') . '-', $deal['dealNumber']);

        foreach (['Negotiation', 'Agreement Signed', 'Token Paid', 'Advance Received', 'Payment Pending', 'Partially Paid', 'Fully Paid', 'Under Transfer', 'Completed'] as $stage) {
            $this->patchStatus($user, $deal['id'], $stage)
                ->assertStatus(200)
                ->assertJsonPath('transaction.dealStatus', $stage);
        }

        // Completed is terminal: further status edits are rejected.
        $this->patchStatus($user, $deal['id'], 'Cancelled')
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_completed_requires_under_transfer(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user);

        $this->patchStatus($user, $deal['id'], 'Completed')
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'A deal can only be marked Completed after it is Under Transfer at MDA.']);
    }

    public function test_deal_cannot_be_created_in_a_terminal_state(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());

        foreach (['Completed', 'Cancelled'] as $terminal) {
            $this->postJson('/api/agency/transactions', [
                'propertyTitle' => 'Terminal State Plot',
                'sellerName' => 'Seller Khan',
                'buyerName' => 'Buyer Ali',
                'agreementAmountPKR' => 10000000,
                'transactionType' => 'Sale',
                'dealStatus' => $terminal,
            ], $this->authHeaders($this->tokenFor($user)))
                ->assertStatus(422)
                ->assertJsonFragment(['message' => 'A new deal cannot be created directly in a terminal state.']);
        }

        // Non-terminal creation still works.
        $this->postJson('/api/agency/transactions', [
            'propertyTitle' => 'Draft Plot',
            'sellerName' => 'Seller Khan',
            'buyerName' => 'Buyer Ali',
            'agreementAmountPKR' => 5000000,
            'transactionType' => 'Sale',
            'dealStatus' => 'Draft',
        ], $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(201)
            ->assertJsonPath('transaction.dealStatus', 'Draft');
    }

    public function test_backward_transition_is_only_one_stage(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user);

        // Forward to Token Paid is allowed from Draft.
        $this->patchStatus($user, $deal['id'], 'Token Paid')->assertStatus(200);

        // One step back is a correction.
        $this->patchStatus($user, $deal['id'], 'Agreement Signed')
            ->assertStatus(200)
            ->assertJsonPath('transaction.dealStatus', 'Agreement Signed');

        // Jumping three stages back is rejected.
        $this->patchStatus($user, $deal['id'], 'Draft')
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_cancelled_deal_is_terminal(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user);

        $this->patchStatus($user, $deal['id'], 'Cancelled')->assertStatus(200);

        $this->patchStatus($user, $deal['id'], 'Negotiation')
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Deal is cancelled — the record is read-only for bookkeeping.']);
    }

    public function test_seeded_agency_manager_can_create_and_update_a_deal(): void
    {
        // Regression: store/update required `manage_deals`, a key that exists
        // in no permission catalogue, so the seeded agency roles (which hold
        // finance.create_transaction / finance.update_transaction) could not
        // work with deals at all.
        $grants = \App\Support\Permissions::agencyRoleGrants('agency_manager');
        $this->assertNotContains('manage_deals', $grants);

        [$user] = $this->agencyUser($grants, 'agency_manager');
        $deal = $this->createDeal($user);

        $this->patchJson(
            "/api/agency/transactions/{$deal['id']}",
            ['buyerName' => 'Updated Buyer'],
            $this->authHeaders($this->tokenFor($user))
        )->assertStatus(200)->assertJsonPath('transaction.buyerName', 'Updated Buyer');
    }

    public function test_linked_dealer_without_user_account_can_be_attached_to_a_deal(): void
    {
        [$user, $agency] = $this->agencyUser($this->financePermissions());

        // A dealer row linked to the agency can be assigned even without a
        // user account; legacy membership-based ownership remains a fallback.
        $dealer = Dealer::create([
            'id' => 'dlr_' . Str::random(10),
            'fullName' => 'Linked Dealer',
            'phone' => '03001234567',
            'agency_id' => $agency->id,
        ]);

        $deal = $this->createDeal($user, ['dealerId' => $dealer->id]);

        $this->assertSame($dealer->id, $deal['dealerId']);
    }

    public function test_agency_cannot_read_another_agencys_deal(): void
    {
        [$userA] = $this->agencyUser($this->financePermissions());
        [$userB] = $this->agencyUser($this->financePermissions());

        $deal = $this->createDeal($userA);

        $this->getJson("/api/agency/transactions/{$deal['id']}", $this->authHeaders($this->tokenFor($userB)))
            ->assertStatus(404);

        // Index is scoped too.
        $rows = $this->getJson('/api/agency/transactions?page=1', $this->authHeaders($this->tokenFor($userB)))
            ->assertStatus(200)
            ->json('transactions');
        $this->assertNotContains($deal['id'], array_column($rows, 'id'));
    }

    public function test_voided_deal_is_read_only_and_audited(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user);

        $this->postJson("/api/agency/transactions/{$deal['id']}/void", ['reason' => 'Buyer withdrew'], $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->patchJson("/api/agency/transactions/{$deal['id']}", ['buyerName' => 'Someone Else'], $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(409);

        $this->assertNotNull(Transaction::find($deal['id'])->voided_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'transaction.void',
            'entity_id' => $deal['id'],
        ]);
    }

    public function test_void_requires_a_reason(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user);

        $this->postJson("/api/agency/transactions/{$deal['id']}/void", [], $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');
    }

    public function test_payments_ledger_updates_collected_and_balance(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user, ['agreementAmountPKR' => 10000000, 'advancePaymentPKR' => 0]);

        $this->postJson("/api/agency/transactions/{$deal['id']}/payments", [
            'amount' => 3000000,
            'type' => 'advance',
            'method' => 'bank_transfer',
            'reference' => 'BANK-123',
        ], $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('totals.collected', 3000000)
            ->assertJsonPath('totals.balance', 7000000);

        $this->getJson("/api/agency/transactions/{$deal['id']}/payments", $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(200)
            ->assertJsonPath('totals.collected', 3000000)
            ->assertJsonPath('totals.agreement', 10000000)
            ->assertJsonPath('totals.balance', 7000000)
            ->assertJsonCount(1, 'payments');

        $transaction = Transaction::find($deal['id']);
        $this->assertEquals('Partially Paid', $transaction->paymentStatus);
        $this->assertEquals(3000000, (int) $transaction->advancePaymentPKR);
    }

    public function test_payment_cannot_exceed_server_limits_or_use_negative_amounts(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user);

        $this->postJson("/api/agency/transactions/{$deal['id']}/payments", ['amount' => -5], $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $this->postJson("/api/agency/transactions/{$deal['id']}/payments", ['amount' => 999999999999999], $this->authHeaders($this->tokenFor($user)))
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');
    }

    public function test_refund_cannot_exceed_amount_previously_collected(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user, [
            'agreementAmountPKR' => 10000000,
            'advancePaymentPKR' => 0,
        ]);
        $headers = $this->authHeaders($this->tokenFor($user));

        $this->postJson("/api/agency/transactions/{$deal['id']}/payments", [
            'amount' => 1000,
            'type' => 'advance',
            'method' => 'cash',
        ], $headers)->assertStatus(201);

        $this->postJson("/api/agency/transactions/{$deal['id']}/payments", [
            'amount' => 1500,
            'type' => 'refund',
            'method' => 'cash',
        ], $headers)
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Refund exceeds the amount previously collected.']);

        $this->assertDatabaseCount('transaction_payments', 1);
        $this->assertSame(1000, (int) Transaction::findOrFail($deal['id'])->advancePaymentPKR);
    }

    public function test_successful_refund_is_positive_nonnegative_row_and_reduces_collected_once(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user, ['agreementAmountPKR' => 1000, 'advancePaymentPKR' => 0]);
        $headers = $this->authHeaders($this->tokenFor($user));

        $this->postJson("/api/agency/transactions/{$deal['id']}/payments", [
            'amount' => 400,
            'type' => 'advance',
            'method' => 'cash',
        ], $headers)->assertStatus(201);

        $this->postJson("/api/agency/transactions/{$deal['id']}/payments", [
            'amount' => 100,
            'type' => 'refund',
            'method' => 'cash',
        ], $headers)
            ->assertStatus(201)
            ->assertJsonPath('totals.collected', 300)
            ->assertJsonPath('totals.balance', 700);

        $this->assertDatabaseHas('transaction_payments', [
            'transaction_id' => $deal['id'],
            'type' => 'refund',
            'amount' => 100,
        ]);
        $this->assertDatabaseMissing('transaction_payments', [
            'transaction_id' => $deal['id'],
            'type' => 'refund',
            'amount' => -100,
        ]);

        $transaction = Transaction::findOrFail($deal['id']);
        $this->assertSame(300.0, $transaction->totalPaid());
        $this->assertSame(300, (int) $transaction->advancePaymentPKR);
        $this->assertSame(700, (int) $transaction->remainingBalancePKR);

        $this->getJson("/api/agency/transactions/{$deal['id']}/payments", $headers)
            ->assertOk()
            ->assertJsonPath('totals.collected', 300)
            ->assertJsonPath('totals.balance', 700);
    }

    public function test_update_recalculates_money_and_status_alias_is_not_silently_ignored(): void
    {
        [$user] = $this->agencyUser($this->financePermissions());
        $deal = $this->createDeal($user, ['agreementAmountPKR' => 1000, 'advancePaymentPKR' => 0]);
        $headers = $this->authHeaders($this->tokenFor($user));

        $this->postJson("/api/agency/transactions/{$deal['id']}/payments", [
            'amount' => 200,
            'type' => 'advance',
            'method' => 'cash',
        ], $headers)->assertStatus(201);

        $this->patchJson("/api/agency/transactions/{$deal['id']}", [
            'agreementAmountPKR' => 500,
            // Derived fields cannot override the payment ledger.
            'advancePaymentPKR' => 999,
            'status' => 'Negotiation',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('transaction.dealStatus', 'Negotiation')
            ->assertJsonPath('transaction.advancePaymentPKR', 200)
            ->assertJsonPath('transaction.remainingBalancePKR', 300)
            ->assertJsonPath('transaction.paymentStatus', 'Partially Paid');

        $stored = Transaction::findOrFail($deal['id']);
        $this->assertSame(200, (int) $stored->advancePaymentPKR);
        $this->assertSame(300, (int) $stored->remainingBalancePKR);
    }

}

