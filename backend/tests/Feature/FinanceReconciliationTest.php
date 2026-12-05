<?php

namespace Tests\Feature;

use App\Models\BusinessRecord;
use App\Models\Commission;
use App\Models\Transaction;
use App\Models\TransactionPayment;
use Illuminate\Support\Facades\Artisan;

class FinanceReconciliationTest extends EnterpriseTestCase
{
    public function test_finance_reconcile_is_read_only_dry_run_and_reports_conflicts(): void
    {
        $agency = $this->makeAgency('Finance Reconcile Agency');
        $property = new \App\Models\Property([
            'title' => 'Test Plot',
            'pricePKR' => 100000,
            'phase' => 'Phase 1',
            'sector' => 'Sector 70-D',
            'sizeSqYards' => 120,
            'type' => 'Residential Plot',
            'status' => 'Available',
            'approval_status' => 'approved',
            'visibility' => 'public',
        ]);
        $property->id = 'prop-x';
        $property->agency_id = $agency->id;
        $property->save();

        $transaction = Transaction::create([
            'id' => 'txn-reconcile-1',
            'dealNumber' => 'TXN-2026-0001',
            'propertyId' => 'prop-x',
            'propertyTitle' => 'Test Plot',
            'sellerName' => 'Seller',
            'buyerName' => 'Buyer',
            'agency_id' => $agency->id,
            'agreementAmountPKR' => 100000,
            'dealStatus' => 'Draft',
        ]);

        // Legacy-only valid transaction -> would_insert, no write.
        BusinessRecord::put('transactions', 'txn-legacy-only', [
            'id' => 'txn-legacy-only',
            'dealNumber' => 'TXN-2026-0002',
            'agency_id' => $agency->id,
            'propertyId' => 'prop-x',
            'propertyTitle' => 'Test Plot',
            'sellerName' => 'Seller',
            'buyerName' => 'Buyer',
            'agreementAmountPKR' => 50000,
            'status' => 'Draft',
        ], $agency->id);

        // Matching relational row -> matched.
        BusinessRecord::put('transactions', 'txn-reconcile-1', [
            'id' => 'txn-reconcile-1',
            'dealNumber' => 'TXN-2026-0001',
            'agency_id' => $agency->id,
            'propertyId' => 'prop-x',
            'propertyTitle' => 'Test Plot',
            'sellerName' => 'Seller',
            'buyerName' => 'Buyer',
            'agreementAmountPKR' => 100000,
            'status' => 'Draft',
        ], $agency->id);

        // Conflicting amount on a unique legacy id -> conflicted, not silently reconciled.
        Transaction::create([
            'id' => 'txn-conflict',
            'dealNumber' => 'TXN-2026-0004',
            'propertyId' => 'prop-x',
            'propertyTitle' => 'Test Plot',
            'sellerName' => 'Seller',
            'buyerName' => 'Buyer',
            'agency_id' => $agency->id,
            'agreementAmountPKR' => 100000,
            'dealStatus' => 'Draft',
        ]);
        BusinessRecord::put('transactions', 'txn-conflict', [
            'id' => 'txn-conflict',
            'dealNumber' => 'TXN-2026-0004',
            'agency_id' => $agency->id,
            'propertyId' => 'prop-x',
            'propertyTitle' => 'Test Plot',
            'sellerName' => 'Seller',
            'buyerName' => 'Buyer',
            'agreementAmountPKR' => 999,
            'status' => 'Draft',
        ], $agency->id);

        // Invalid payload -> rejected.
        BusinessRecord::put('transactions', 'txn-bad', [
            'id' => 'txn-bad',
            'dealNumber' => 'TXN-2026-0003',
            'agency_id' => $agency->id,
            'propertyId' => 'prop-x',
            'sellerName' => 'Seller',
            'buyerName' => 'Buyer',
            'agreementAmountPKR' => 'not-a-number',
            'status' => 'Draft',
        ], $agency->id);

        // Unknown field/status preserved in report, not mapped.
        BusinessRecord::put('payments', 'pay-1', [
            'id' => 'pay-1',
            'transactionId' => 'txn-reconcile-1',
            'amountPKR' => 10,
            'receipt_no' => 'R-1',
            'agency_id' => $agency->id,
            'someUnmappedField' => 'x',
        ], $agency->id);

        $before = BusinessRecord::count() . '|' . Transaction::count() . '|' . TransactionPayment::count() . '|' . Commission::count();

        $exit = Artisan::call('finance:reconcile', ['--format' => 'json', '--agency' => $agency->id]);
        $json = json_decode(Artisan::output(), true);

        $after = BusinessRecord::count() . '|' . Transaction::count() . '|' . TransactionPayment::count() . '|' . Commission::count();

        $this->assertSame(0, $exit);
        $this->assertSame($before, $after, 'reconciliation must not write');
        $this->assertFalse($json['applied']);
        $this->assertSame(0, $json['writes']);
        $this->assertSame('read-only-dry-run', $json['mode']);

        $tx = $json['collections']['transactions'];
        $this->assertSame(4, $tx['legacy']);
        $this->assertGreaterThanOrEqual(1, $tx['matched']);
        $this->assertGreaterThanOrEqual(1, $tx['would_insert']);
        $this->assertGreaterThanOrEqual(1, $tx['conflicted']);
        $this->assertGreaterThanOrEqual(1, $tx['rejected']);
        $this->assertContains('txn-legacy-only', $tx['would_insert_ids']);

        $pay = $json['collections']['payments'];
        $this->assertContains('someUnmappedField', $pay['unknown_unmapped_fields']);
        $this->assertSame(1, $pay['would_insert']);

        // Repeating a read-only dry-run is idempotent and does not change data or findings.
        $secondExit = Artisan::call('finance:reconcile', ['--format' => 'json', '--agency' => $agency->id]);
        $second = json_decode(Artisan::output(), true);
        $this->assertSame(0, $secondExit);
        $this->assertSame($json['collections'], $second['collections']);
        $this->assertSame($json['relational'], $second['relational']);
        $this->assertSame(0, $second['writes']);
        $this->assertFalse($second['applied']);
        $this->assertSame($before, BusinessRecord::count() . '|' . Transaction::count() . '|' . TransactionPayment::count() . '|' . Commission::count());
    }
}
