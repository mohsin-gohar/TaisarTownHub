<?php

namespace Tests\Unit;

use App\Services\AgencyStorageQuotaService;
use PHPUnit\Framework\TestCase;

class AgencyStorageQuotaArithmeticTest extends TestCase
{
    public function test_default_free_quota_is_exactly_2gb(): void
    {
        $this->assertSame(2147483648, AgencyStorageQuotaService::DEFAULT_LIMIT_BYTES);
        $this->assertSame(AgencyStorageQuotaService::DEFAULT_LIMIT_BYTES, AgencyStorageQuotaService::AGENCY_STORAGE_QUOTA_BYTES);
    }

    public function test_would_exceed_allows_exactly_to_quota(): void
    {
        $q = new AgencyStorageQuotaService();
        $this->assertFalse($q->wouldExceed(1000, 600, 0, 400)); // exactly up to quota succeeds
        $this->assertFalse($q->wouldExceed(1000, 600, 0, 399)); // below
        $this->assertTrue($q->wouldExceed(1000, 600, 0, 401));  // exceeds
        $this->assertTrue($q->wouldExceed(1000, 600, 100, 301)); // active reservations count
        $this->assertFalse($q->wouldExceed(1000, 600, 100, 300)); // exactly remaining incl reserved
        $this->assertTrue($q->wouldExceed(0, 0, 0, 1)); // zero storage = no storage, NOT unlimited
        $this->assertFalse($q->wouldExceed(0, 0, 0, 0));
    }

    public function test_unlimited_limit_null_never_blocks(): void
    {
        $q = new AgencyStorageQuotaService();
        $this->assertFalse($q->wouldExceed(null, PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX));
    }

    public function test_negative_counters_cannot_create_negative_usage(): void
    {
        $q = new AgencyStorageQuotaService();
        // used/reserved/requested are clamped to >=0.
        $this->assertFalse($q->wouldExceed(1000, -5, -5, -5));
        $this->assertTrue($q->wouldExceed(1000, -5, -5, 1001));
    }
}
