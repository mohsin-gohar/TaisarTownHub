<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\AgencyMember;
use App\Models\AgencyStorageQuota;
use App\Models\AgencyStorageReservation;
use App\Models\Document;
use App\Models\Role;
use App\Models\User;
use App\Services\AgencyStorageQuotaService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * REAL concurrent-process verification against isolated local MySQL-compatible
 * database. Separate PHP processes + independent PDO connections. NOT sequential
 * simulation. Scenario: 2GB quota, 1GB permanent usage, two independent 700MB
 * reservation attempts simultaneously. No production DB. No production files.
 *
 * Requires DB driver `mysql` + isolated test DB (e.g. taisartownhub_quota_test).
 */
class AgencyStorageQuotaConcurrencyTest extends TestCase
{
    private const GB = 1073741824; // 1GB
    private const MB700 = 734003200; // 700MB
    private const LIMIT_2GB = 2147483648; // 2GB

    /** @var array<string,array<int,string>> */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Real concurrency requires isolated local MySQL-compatible mysqld.');
        }

        Artisan::call('migrate', ['--force' => true]); // safe; isolated test DB; NOT migrate:fresh/db:wipe
        $this->created = [];
    }

    protected function tearDown(): void
    {
        // Remove documents first (documents.agency_id restrictOnDelete).
        foreach ($this->created['agencies'] ?? [] as $agencyId) {
            DB::table('documents')->where('agency_id', $agencyId)->delete();
            DB::table('agency_storage_reservations')->where('agency_id', $agencyId)->delete();
            DB::table('agency_storage_quotas')->where('agency_id', $agencyId)->delete();
            DB::table('agency_members')->where('agency_id', $agencyId)->delete();
        }
        foreach (array_reverse($this->created) as $table => $ids) {
            if ($table === 'agencies') {
                continue; // last
            }
            foreach ($ids as $id) {
                DB::table($table)->where('id', $id)->delete();
            }
        }
        foreach ($this->created['agencies'] ?? [] as $agencyId) {
            DB::table('agencies')->where('id', $agencyId)->delete();
        }
        parent::tearDown();
    }

    private function track(string $table, string $id): void
    {
        $this->created[$table][] = $id;
    }

    private function makeAgency(): Agency
    {
        $agency = new Agency([
            'name' => 'Quota Concurrency ' . Str::random(6),
            'slug' => 'quota-conc-' . Str::random(8),
            'status' => 'active',
            'verification_status' => 'verified',
        ]);
        $agency->id = 'agy_' . Str::random(12);
        $agency->save();
        $this->track('agencies', $agency->id);
        return $agency;
    }

    private function runReservation(string $agencyId, int $bytes, string $token, string $source = 'concurrency_worker'): Process
    {
        $worker = base_path('tests/Support/quota_concurrency_worker.php');
        $process = new Process(
            [PHP_BINARY, $worker, $agencyId, (string) $bytes, $token, $source],
            base_path(),
            null,
            null,
            120
        );
        $process->start();
        return $process;
    }

    /** @return array<string,mixed> */
    private function workerResult(Process $process): array
    {
        $process->wait();
        $output = $process->getOutput();
        $start = strpos($output, '{');
        $end = strrpos($output, '}');
        $decoded = ($start !== false && $end !== false)
            ? json_decode(substr($output, $start, $end - $start + 1), true)
            : null;

        if (!is_array($decoded)) {
            $this->fail('Concurrency worker failed: ' . $output . ' STDERR=' . $process->getErrorOutput());
        }

        return $decoded;
    }

    private function makeFixtureWith1GBUsageAnd2GBQuota(Agency $agency, ?User $user = null): void
    {
        AgencyStorageQuota::create([
            'agency_id' => $agency->id,
            'limit_bytes' => self::LIMIT_2GB,
            'is_unlimited' => false,
        ]);

        Document::create([
            'id' => 'doc_' . bin2hex(random_bytes(8)),
            'agency_id' => $agency->id,
            'category' => 'other',
            'title' => '1GB Existing',
            'original_name' => 'existing.pdf',
            'stored_name' => 'existing.pdf',
            'disk_path' => 'existing.pdf',
            'storage_disk' => 'documents',
            'mime_type' => 'application/pdf',
            'size_bytes' => self::GB,
            'version' => 1,
            'status' => 'active',
            'scan_status' => 'scanned_clean',
            'uploaded_by' => $user?->id,
        ]);
    }

    public function test_real_two_process_2gb_1gb_two_700mb_simultaneous_reservations(): void
    {
        $agency = $this->makeAgency();
        $this->makeFixtureWith1GBUsageAnd2GBQuota($agency);

        $q = app(AgencyStorageQuotaService::class);
        $this->assertSame(self::GB, $q->usedBytes($agency->id));
        $this->assertSame(self::LIMIT_2GB, $q->limitBytes($agency->fresh()));
        $this->assertSame(0, $q->reservedBytes($agency->id));

        // Launch BOTH processes before waiting for either; separate PHP/PDO.
        $a = $this->runReservation($agency->id, self::MB700, 'conc-a-' . Str::uuid(), 'upload-A');
        $b = $this->runReservation($agency->id, self::MB700, 'conc-b-' . Str::uuid(), 'upload-B');

        $resultA = $this->workerResult($a);
        $resultB = $this->workerResult($b);

        $accepted = array_filter([$resultA, $resultB], fn ($r) => ($r['accepted'] ?? false) === true);
        $rejected = array_filter([$resultA, $resultB], fn ($r) => ($r['accepted'] ?? false) === false);

        $this->assertCount(1, $accepted, 'exactly one 700MB reservation accepted');
        $this->assertCount(1, $rejected, 'second simultaneous 700MB rejected');
        $this->assertSame('storage_quota_exceeded', $rejected[array_key_first($rejected)]['code'] ?? null);

        // combined permanent usage + active reservations never exceeds 2GB
        $used = $q->usedBytes($agency->id);
        $reserved = $q->reservedBytes($agency->id);
        $this->assertSame(self::GB, $used);
        $this->assertSame(self::MB700, $reserved);
        $this->assertLessThanOrEqual(self::LIMIT_2GB, $used + $reserved);
        $this->assertGreaterThanOrEqual(0, $used);
        $this->assertGreaterThanOrEqual(0, $reserved);

        // no duplicate reservation; no leaked reservation from rejected process
        $this->assertSame(1, DB::table('agency_storage_reservations')->where('agency_id', $agency->id)->count());
        $this->assertSame(1, DB::table('agency_storage_reservations')->where('agency_id', $agency->id)->where('status', 'active')->count());
        $this->assertSame(0, DB::table('agency_storage_reservations')->where('agency_id', $agency->id)->where('bytes', '<', 0)->count());

        $check = DB::select('CHECK TABLE `agency_storage_reservations`');
        $this->assertNotEmpty($check);
        $this->assertSame('OK', $check[0]->Msg_text ?? null);

        // release accepted reservation; rejected one left nothing. No leaks.
        $acceptedId = (string) (array_values($accepted)[0]['id'] ?? '');
        $q->releaseReservation($acceptedId);
        $this->assertSame(0, $q->reservedBytes($agency->id));
        $this->assertSame(self::GB, $q->usedBytes($agency->id));
        $this->assertLessThanOrEqual(self::LIMIT_2GB, $q->usedBytes($agency->id) + $q->reservedBytes($agency->id));

        // table retained; not destructive
        $this->assertSame(1, DB::table('agency_storage_reservations')->where('agency_id', $agency->id)->count());
    }

    public function test_real_two_process_individually_fit_but_together_exceed_remaining(): void
    {
        $agency = $this->makeAgency();
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100, 'is_unlimited' => false]);
        Document::create([
            'id' => 'doc_' . bin2hex(random_bytes(8)), 'agency_id' => $agency->id, 'category' => 'other',
            'title' => 'half', 'original_name' => 'h', 'stored_name' => 'h', 'disk_path' => 'h',
            'storage_disk' => 'documents', 'mime_type' => 'application/pdf', 'size_bytes' => 50,
            'version' => 1, 'status' => 'active', 'scan_status' => 'scanned_clean',
        ]);

        $a = $this->runReservation($agency->id, 30, 'fit-a-' . Str::uuid());
        $b = $this->runReservation($agency->id, 30, 'fit-b-' . Str::uuid());
        $results = [$this->workerResult($a), $this->workerResult($b)];

        $accepted = array_filter($results, fn ($r) => ($r['accepted'] ?? false) === true);
        $this->assertCount(1, $accepted);
        $q = app(AgencyStorageQuotaService::class);
        $this->assertSame(50, $q->usedBytes($agency->id));
        $this->assertSame(30, $q->reservedBytes($agency->id));
        $this->assertLessThanOrEqual(100, $q->usedBytes($agency->id) + $q->reservedBytes($agency->id));
        $this->assertSame(1, DB::table('agency_storage_reservations')->where('agency_id', $agency->id)->count());
    }

    public function test_real_two_process_same_tenant_scoped_token_no_double_counting(): void
    {
        $agency = $this->makeAgency();
        AgencyStorageQuota::create(['agency_id' => $agency->id, 'limit_bytes' => 100, 'is_unlimited' => false]);

        $token = 'retry-' . Str::uuid();
        $a = $this->runReservation($agency->id, 40, $token, 'retry-A');
        $b = $this->runReservation($agency->id, 40, $token, 'retry-B');
        $results = [$this->workerResult($a), $this->workerResult($b)];

        $accepted = array_filter($results, fn ($r) => ($r['accepted'] ?? false) === true);
        // Both callers may see accepted, but same tenant-scoped token inserts once.
        $this->assertSame(1, count(array_unique(array_column($accepted, 'id'))));
        $q = app(AgencyStorageQuotaService::class);
        $this->assertSame(40, $q->reservedBytes($agency->id)); // not 80
        $this->assertSame(1, DB::table('agency_storage_reservations')->where('agency_id', $agency->id)->count());
        $this->assertSame(1, DB::table('agency_storage_reservations')->where('token', $agency->id . ':' . $token)->count());
    }
}
