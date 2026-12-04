<?php

namespace Tests\Unit;

use App\Services\CloudflareR2Storage;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class R2ObjectStoreTest extends TestCase
{
    protected function setUp(): void
    {
        // Boot the app WITHOUT the Tests\TestCase MySQL session setup;
        // this test only needs `Storage::fake`, no database.
        \Illuminate\Foundation\Testing\TestCase::setUp($this);
        Storage::fake(CloudflareR2Storage::DISK);
    }

    public function test_key_builds_private_tenant_prefix(): void
    {
        $s = new CloudflareR2Storage();
        $k = $s->key('agency-123', 'documents', 'file.pdf');
        $this->assertSame('agency/agency-123/documents/file.pdf', $k);
        $this->assertStringStartsWith('agency/agency-123/documents/', $k);
    }

    public function test_key_supports_all_kinds(): void
    {
        $s = new CloudflareR2Storage();
        foreach (CloudflareR2Storage::KINDS as $kind) {
            $this->assertSame("agency/a1/{$kind}/x", $s->key('a1', $kind, 'x'));
        }
    }

    public function test_key_rejects_unknown_kind(): void
    {
        $this->expectException(\RuntimeException::class);
        (new CloudflareR2Storage())->key('a1', 'secrets', 'x');
    }

    public function test_key_rejects_empty_agency(): void
    {
        $this->expectException(\RuntimeException::class);
        (new CloudflareR2Storage())->key('', 'documents', 'x');
    }

    public function test_key_rejects_empty_object_name(): void
    {
        $this->expectException(\RuntimeException::class);
        (new CloudflareR2Storage())->key('a1', 'documents', '   ');
    }

    public function test_key_sanitizes_path_traversal_and_absolute(): void
    {
        $s = new CloudflareR2Storage();
        $k = $s->key('a1', 'documents', '../../etc/passwd');
        $this->assertStringNotContainsString('..', $k);
        $this->assertStringNotContainsString('/..', $k);
        $this->assertStringNotContainsString('../', $k);
        $this->assertStringStartsWith('agency/a1/documents/', $k);
        $this->assertStringNotContainsString('agency/..', $k);
        $this->assertStringStartsNotWith('/', $k);
        // `..` segments removed; remaining stay under the tenant prefix
        $this->assertSame('agency/a1/documents/etc/passwd', $k);
    }

    public function test_key_sanitizes_backslashes(): void
    {
        $s = new CloudflareR2Storage();
        $k = $s->key('a1', 'documents', 'a\\b\\c.txt');
        $this->assertStringNotContainsString('\\', $k);
        $this->assertSame('agency/a1/documents/a/b/c.txt', $k);
    }

    public function test_put_get_exists_delete_round_trip(): void
    {
        $s = new CloudflareR2Storage();
        $key = $s->key('a1', 'documents', 'hello.txt');
        $s->putObject($key, 'world', 'text/plain');
        $this->assertTrue($s->exists($key));
        $this->assertSame('world', $s->getObject($key));
        $this->assertTrue($s->deleteObject($key));
        $this->assertFalse($s->exists($key));
        $this->assertTrue($s->deleteObject($key)); // absent => true
    }

    public function test_get_missing_returns_null(): void
    {
        $this->assertNull((new CloudflareR2Storage())->getObject('agency/a1/documents/nope.txt'));
    }

    public function test_orphan_keys_returns_objects_not_known(): void
    {
        $s = new CloudflareR2Storage();
        $known = $s->key('a1', 'documents', 'known.txt');
        $orphan = $s->key('a1', 'documents', 'orphan.txt');
        $s->putObject($known, 'k');
        $s->putObject($orphan, 'o');

        $orphans = $s->orphanKeys([$known], 'agency/a1/documents');
        $this->assertContains($orphan, $orphans);
        $this->assertNotContains($known, $orphans);
    }

    public function test_no_permanent_public_url_method_exists(): void
    {
        // Downloads must use authenticated Laravel streaming; only a
        // short-lived `temporaryUrl`, never a permanent public URL.
        $this->assertTrue(method_exists(CloudflareR2Storage::class, 'temporaryUrl'));
        $this->assertFalse(method_exists(CloudflareR2Storage::class, 'publicUrl'));
    }

    public function test_list_objects_or_fail_distinguishes_failure_from_empty(): void
    {
        $store = new CloudflareR2Storage();

        // A genuinely empty (but reachable) prefix is a successful empty list.
        $this->assertSame([], $store->listObjectsOrFail('agency/empty'));

        // A listing failure must be null, NOT [] — otherwise reconciliation
        // would report every referenced object as missing.
        Storage::set(CloudflareR2Storage::DISK, new class extends \Illuminate\Filesystem\FilesystemAdapter
        {
            public function __construct() {}

            public function files($directory = null, $recursive = false)
            {
                throw new \RuntimeException('simulated listing failure');
            }
        });

        $this->assertNull($store->listObjectsOrFail('agency'));
        // Legacy helper keeps its lenient contract for non-destructive callers.
        $this->assertSame([], $store->listObjects('agency'));
    }
}
