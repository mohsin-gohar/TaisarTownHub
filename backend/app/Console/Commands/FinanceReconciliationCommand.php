<?php

namespace App\Console\Commands;

use App\Models\BusinessRecord;
use App\Models\Commission;
use App\Models\Dealer;
use App\Models\PaymentSchedule;
use App\Models\Property;
use App\Models\Transaction;
use App\Models\TransactionPayment;
use Illuminate\Console\Command;

/**
 * READ-ONLY finance reconciliation dry-run.
 *
 * Compares legacy `business_records` finance collections with relational
 * `transactions` / `transaction_payments` / `commissions` / `payment_schedules`.
 * Never writes, merges, deletes, or applies a cutover. No customer payloads
 * are printed. Unknown field/status mappings are reported, not invented.
 */
class FinanceReconciliationCommand extends Command
{
    protected $signature = 'finance:reconcile
        {--agency= : limit to a single agency_id}
        {--collection= : transactions|payments|commissions (default all)}
        {--format=table : table|json}';

    protected $description = 'Read-only dry-run reconciliation of legacy finance vs relational finance (no writes)';

    private const COLLECTIONS = ['transactions', 'payments', 'commissions'];

    /** Transaction statuses that cannot be automatically equated. */
    private const STATUS_FRONTEND = [
        'Draft','Negotiation','Agreement Signed','Token Paid','Advance Received','Payment Pending',
        'Partially Paid','Fully Paid','Under Transfer','Completed','Cancelled',
    ];

    private const STATUS_RELATIONAL_FINANCE = [
        'Draft','Negotiation','Agreed','Completed','Cancelled','Agreement Signed','Token Paid',
        'Advance Received','Payment Pending','Partially Paid','Fully Paid','Under Transfer',
    ];

    public function handle(): int
    {
        $agency = $this->option('agency');
        $agency = $agency !== null && $agency !== '' ? (string) $agency : null;
        $collection = $this->option('collection');
        $collections = $collection ? [strtolower((string) $collection)] : self::COLLECTIONS;

        foreach ($collections as $name) {
            if (!in_array($name, self::COLLECTIONS, true)) {
                $this->error("Unknown collection `{$name}`.");
                return 2;
            }
        }

        $report = [
            'mode' => 'read-only-dry-run',
            'writes' => 0,
            'applied' => false,
            'canonical_recommendation' => 'relational finance is the eventual canonical target; owner approval + verified backup + scratch restore required; legacy `business_records` retained; no silent field/status mapping',
            'generated_at' => now()->toIso8601String(),
            'agency_id' => $agency,
            'collections' => [],
        ];

        foreach ($collections as $name) {
            $report['collections'][$name] = $this->reconcileCollection($name, $agency);
        }

        $report['relational'] = [
            'transactions' => $this->safeCount(Transaction::query()->whereNull('deleted_at'), $agency),
            'transaction_payments' => $this->safeCount(TransactionPayment::query()->whereNull('deleted_at'), $agency),
            'commissions' => $this->safeCount(Commission::query(), $agency),
            'payment_schedules' => $this->safeCount(PaymentSchedule::query(), $agency),
        ];
        $report['notes'] = [
            'No financial/database write path exists in this command; `applied` is always false and `writes` is always 0.',
            'Output is only printed to stdout; no file or database is written.',
            'Unknown/unmapped fields and statuses are listed; no migration is generated.',
            '`payment_schedules` has no legacy collection in this command; verify separately.',
            'No sensitive payload, secret, APP_KEY, email body, document content, or receipt detail is printed.',
        ];

        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($this->option('format') === 'json') {
            $this->line($json);
        } else {
            $this->table(
                ['collection', 'legacy', 'matched', 'would_insert', 'conflicted', 'rejected', 'writes'],
                collect($report['collections'])->map(fn ($r, $name) => [
                    $name, $r['legacy'], $r['matched'], $r['would_insert'], $r['conflicted'], $r['rejected'], 0,
                ])->values()->all()
            );
            $this->line('mode=read-only-dry-run applied=false writes=0');
        }

        return 0;
    }

    /** @return array<string,mixed> */
    private function reconcileCollection(string $collection, ?string $agency): array
    {
        $query = BusinessRecord::query()->where('collection', $collection)->whereNull('deleted_at');
        if ($agency !== null) {
            $query->where('agency_id', $agency);
        }
        $legacyRows = $query->orderBy('collection')->orderBy('record_id')->get();

        $matched = 0;
        $wouldInsert = 0;
        $conflicted = 0;
        $rejected = 0;
        $conflicts = [];
        $rejects = [];
        $wouldInsertIds = [];
        $unknownFields = [];
        $unknownStatuses = [];
        $seenDealNumbers = [];
        $seenReceipts = [];

        foreach ($legacyRows as $row) {
            $payload = is_array($row->payload) ? $row->payload : [];
            $recordId = trim((string) $row->record_id);
            $rowAgency = $row->agency_id !== null ? (string) $row->agency_id : (isset($payload['agency_id']) ? (string) $payload['agency_id'] : null);

            $unknownFields = array_values(array_unique(array_merge($unknownFields, $this->unknownFields($collection, $payload))));
            $unknownStatuses = array_values(array_unique(array_merge($unknownStatuses, $this->unknownStatuses($collection, $payload))));

            // rejected
            $reasons = [];
            if ($recordId === '') $reasons[] = 'missing_record_id';
            if ($rowAgency === null || $rowAgency === '') $reasons[] = 'missing_agency_id';
            if ($agency !== null && $rowAgency !== $agency) $reasons[] = 'agency_mismatch';

            if ($collection === 'transactions') {
                $amount = $payload['agreementAmountPKR'] ?? $payload['dealAmountPKR'] ?? $payload['amount'] ?? null;
                if (!is_numeric($amount)) $reasons[] = 'invalid_or_missing_amount';
                if (empty($payload['propertyId'])) $reasons[] = 'missing_property_id';
                if (empty($payload['sellerName'])) $reasons[] = 'missing_seller_name';
                if (empty($payload['buyerName'])) $reasons[] = 'missing_buyer_name';
                $dealNumber = trim((string) ($payload['dealNumber'] ?? ''));
                if ($dealNumber === '') $reasons[] = 'missing_deal_number';
                if ($dealNumber !== '' && isset($seenDealNumbers[$rowAgency . '|' . $dealNumber])) $reasons[] = 'duplicate_deal_number_in_legacy';
                if ($dealNumber !== '') $seenDealNumbers[$rowAgency . '|' . $dealNumber] = true;

                // `would_insert` must not imply insertable orphaned references.
                if (!empty($payload['propertyId']) && $rowAgency !== null
                    && !Property::whereKey((string) $payload['propertyId'])
                        ->where('agency_id', $rowAgency)
                        ->whereNull('deleted_at')
                        ->exists()) {
                    $reasons[] = 'missing_or_cross_agency_property';
                }
                $dealerId = (string) ($payload['dealerId'] ?? $payload['dealer_id'] ?? '');
                if ($dealerId !== '' && $rowAgency !== null
                    && !Dealer::whereKey($dealerId)->where('agency_id', $rowAgency)->exists()) {
                    $reasons[] = 'missing_or_cross_agency_dealer';
                }
            } elseif ($collection === 'payments') {
                $amount = $payload['amountPKR'] ?? $payload['amount'] ?? null;
                if (!is_numeric($amount)) $reasons[] = 'invalid_or_missing_amount';
                if (empty($payload['transactionId'] ?? $payload['transaction_id'] ?? null)) $reasons[] = 'missing_transaction_id';
                $receipt = trim((string) ($payload['receipt_no'] ?? $payload['receiptNo'] ?? ''));
                if ($receipt !== '' && isset($seenReceipts[$receipt])) $reasons[] = 'duplicate_receipt_in_legacy';
                if ($receipt !== '') $seenReceipts[$receipt] = true;

                $transactionId = (string) ($payload['transactionId'] ?? $payload['transaction_id'] ?? '');
                if ($transactionId !== '' && $rowAgency !== null
                    && !Transaction::whereKey($transactionId)->where('agency_id', $rowAgency)->whereNull('deleted_at')->exists()) {
                    $reasons[] = 'orphan_or_cross_agency_transaction';
                }
            } elseif ($collection === 'commissions') {
                $amount = $payload['amountPKR'] ?? $payload['amount'] ?? null;
                if (!is_numeric($amount)) $reasons[] = 'invalid_or_missing_amount';
                if (empty($payload['transactionId'] ?? $payload['transaction_id'] ?? null)) $reasons[] = 'missing_transaction_id';

                $transactionId = (string) ($payload['transactionId'] ?? $payload['transaction_id'] ?? '');
                if ($transactionId !== '' && $rowAgency !== null
                    && !Transaction::whereKey($transactionId)->where('agency_id', $rowAgency)->whereNull('deleted_at')->exists()) {
                    $reasons[] = 'orphan_or_cross_agency_transaction';
                }
            }

            if ($reasons !== []) {
                $rejected++;
                $rejects[] = ['record_id' => $recordId, 'agency_id' => $rowAgency, 'reasons' => array_values(array_unique($reasons))];
                continue;
            }

            // match
            $matchedExisting = false;
            $conflictReasons = [];
            if ($collection === 'transactions') {
                $existing = Transaction::query()->where('id', $recordId)->whereNull('deleted_at')->first();
                if ($existing) {
                    $matchedExisting = true;
                    if ((string) $existing->agency_id !== (string) $rowAgency) $conflictReasons[] = 'agency_mismatch';
                    if ($existing->dealNumber !== ($payload['dealNumber'] ?? null)) $conflictReasons[] = 'deal_number_mismatch';
                    $existingAmount = (float) $existing->agreementAmountPKR;
                    $legacyAmount = (float) ($payload['agreementAmountPKR'] ?? $payload['dealAmountPKR'] ?? $payload['amount'] ?? 0);
                    if (abs($existingAmount - $legacyAmount) > 0.01) $conflictReasons[] = 'agreement_amount_mismatch';
                    // Unknown status mapping is conflict, not silent equate.
                    $legacyStatus = (string) ($payload['status'] ?? $payload['dealStatus'] ?? '');
                    if ($legacyStatus !== '' && $existing->dealStatus !== $legacyStatus) $conflictReasons[] = 'status_mismatch_or_unmapped_status';
                } else {
                    $byDeal = Transaction::query()->where('dealNumber', $payload['dealNumber'] ?? '')->whereNull('deleted_at')->first();
                    if ($byDeal) { $matchedExisting = true; $conflictReasons[] = 'id_mismatch_same_deal_number'; }
                }
            } elseif ($collection === 'payments') {
                $existing = TransactionPayment::query()->whereKey($recordId)->whereNull('deleted_at')->first();
                if ($existing) {
                    $matchedExisting = true;
                    if ((string) $existing->agency_id !== (string) $rowAgency) $conflictReasons[] = 'agency_mismatch';
                    $legacyAmount = (float) ($payload['amountPKR'] ?? $payload['amount'] ?? 0);
                    if (abs((float) $existing->amount - $legacyAmount) > 0.01) $conflictReasons[] = 'amount_mismatch';
                    $receipt = trim((string) ($payload['receipt_no'] ?? $payload['receiptNo'] ?? ''));
                    if ($receipt !== '' && (string) $existing->receipt_no !== $receipt) $conflictReasons[] = 'receipt_mismatch';
                } else {
                    $receipt = trim((string) ($payload['receipt_no'] ?? $payload['receiptNo'] ?? ''));
                    if ($receipt !== '') {
                        $byReceipt = TransactionPayment::query()->where('receipt_no', $receipt)->whereNull('deleted_at')->first();
                        if ($byReceipt) { $matchedExisting = true; $conflictReasons[] = 'id_mismatch_same_receipt'; }
                    }
                }
            } else { // commissions
                $existing = Commission::query()->whereKey($recordId)->first();
                if ($existing) {
                    $matchedExisting = true;
                    if ((string) $existing->agency_id !== (string) $rowAgency) $conflictReasons[] = 'agency_mismatch';
                    $legacyAmount = (float) ($payload['amountPKR'] ?? $payload['amount'] ?? 0);
                    if (abs((float) $existing->amount - $legacyAmount) > 0.01) $conflictReasons[] = 'amount_mismatch';
                }
            }

            if ($conflictReasons !== []) {
                $conflicted++;
                $conflicts[] = ['record_id' => $recordId, 'agency_id' => $rowAgency, 'reasons' => array_values(array_unique($conflictReasons))];
                continue;
            }

            if ($matchedExisting) {
                $matched++;
            } else {
                $wouldInsert++;
                $wouldInsertIds[] = $recordId;
            }
        }

        return [
            'legacy' => $legacyRows->count(),
            'matched' => $matched,
            'would_insert' => $wouldInsert,
            'would_insert_ids' => $wouldInsertIds,
            'conflicted' => $conflicted,
            'rejected' => $rejected,
            'conflicts' => $conflicts,
            'rejects' => $rejects,
            'unknown_unmapped_fields' => $unknownFields,
            'unknown_unmapped_statuses' => $unknownStatuses,
            'writes' => 0,
        ];
    }

    /** @param array<string,mixed> $payload @return string[] */
    private function unknownFields(string $collection, array $payload): array
    {
        $known = [
            'transactions' => [
                'id','dealNumber','dealDate','propertyId','propertyTitle','plotNumber','fileNumber','sector','sellerId','sellerName','buyerId','buyerName','dealerId','dealerName',
                'transactionType','agreementAmountPKR','purchaseAmountPKR','finalSellingAmountPKR','dealAmountPKR','advancePaymentPKR','advancePKR','remainingBalancePKR','balancePKR',
                'commissionAmountPKR','commissionPKR','commissionPaidPKR','commissionStatus','transactionDate','expectedPossessionDate','paymentMethod','paymentMode','paymentStatus','status',
                'internalRemarks','notes','documents','voided','voidReason','voidedBy','voidedAt','deletedAt','deletedBy','approved_at','approved_by','agency_id','amount','dealStatus',
            ],
            'payments' => ['id','transactionId','transaction_id','amountPKR','amount','method','paidAt','received_at','recordedBy','recorded_by','note','notes','receipt_no','receiptNo','reference','type','agency_id','deletedAt','deleted_at'],
            'commissions' => ['id','transactionId','transaction_id','dealerId','dealer_id','dealerName','amountPKR','amount','paidPKR','paid_amount','payouts','status','accruedOn','accrued_at','note','notes','agency_id','deletedAt','deleted_at'],
        ][$collection] ?? [];

        return array_values(array_diff(array_keys($payload), $known));
    }

    /** @param array<string,mixed> $payload @return string[] */
    private function unknownStatuses(string $collection, array $payload): array
    {
        $statuses = [];
        if ($collection === 'transactions') {
            $s = (string) ($payload['status'] ?? $payload['dealStatus'] ?? '');
            if ($s !== '' && !in_array($s, array_unique(array_merge(self::STATUS_FRONTEND, self::STATUS_RELATIONAL_FINANCE)), true)) $statuses[] = $s;
        } elseif ($collection === 'commissions') {
            $s = (string) ($payload['status'] ?? '');
            if ($s !== '' && !in_array($s, ['Pending Accrual','Accrued','Partially Paid','Paid','Cancelled','pending','accrued','partially_paid','paid','cancelled'], true)) $statuses[] = $s;
        }
        return $statuses;
    }

    private function safeCount($query, ?string $agency, bool $hasAgency = true): int
    {
        if ($agency !== null && $hasAgency) {
            $query->where('agency_id', $agency);
        }
        return (int) $query->count();
    }
}
