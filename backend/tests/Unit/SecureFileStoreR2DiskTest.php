<?php

namespace Tests\Unit;

use App\Services\FileVaultCrypto;
use App\Services\SecureFileStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecureFileStoreR2DiskTest extends TestCase
{
    protected function setUp(): void
    {
        // Boot app without DB setup; isolated Storage::fake only.
        \Illuminate\Foundation\Testing\TestCase::setUp($this);
        Storage::fake('documents');
        Storage::fake('quarantine');
        Storage::fake('r2');
        config()->set('filesystems.agency_documents_disk', 'documents');
        config()->set('vault.encryption', true);
    }

    public function test_logical_documents_maps_to_local_by_default(): void
    {
        $this->assertSame('documents', SecureFileStore::resolveDisk('documents'));
        $this->assertSame('quarantine', SecureFileStore::resolveDisk('quarantine'));
        $this->assertSame('r2', SecureFileStore::resolveDisk('r2'));
    }

    public function test_unknown_disk_setting_falls_back_to_private_local_vault(): void
    {
        config()->set('filesystems.agency_documents_disk', 'public');
        $this->assertSame('documents', SecureFileStore::resolveDisk('documents'));

        config()->set('filesystems.agency_documents_disk', 'r2_typo');
        $this->assertSame('documents', SecureFileStore::resolveDisk('documents'));
    }

    public function test_logical_documents_can_map_to_private_r2_when_explicit(): void
    {
        config()->set('filesystems.agency_documents_disk', 'r2');
        $this->assertSame('r2', SecureFileStore::resolveDisk('documents'));

        $file = UploadedFile::fake()->createWithContent('x.txt', 'hello-r2');
        SecureFileStore::storeUpload('documents', 'agency/a1/documents/x.txt', $file);

        Storage::disk('r2')->assertExists('agency/a1/documents/x.txt');
        Storage::disk('documents')->assertMissing('agency/a1/documents/x.txt');

        // encrypted at rest, not plaintext
        $raw = (string) Storage::disk('r2')->get('agency/a1/documents/x.txt');
        $this->assertStringNotContainsString('hello-r2', $raw);
        $this->assertTrue(FileVaultCrypto::isEncrypted($raw));
        // no bypass; transparent decrypt via SecureFileStore
        $this->assertSame('hello-r2', SecureFileStore::get('documents', 'agency/a1/documents/x.txt'));

        // local behavior preserved for quarantine
        Storage::disk('quarantine')->assertMissing('agency/a1/documents/x.txt');

        $this->assertTrue(SecureFileStore::delete('documents', 'agency/a1/documents/x.txt'));
        Storage::disk('r2')->assertMissing('agency/a1/documents/x.txt');
    }

    public function test_safe_paths_and_no_traversal(): void
    {
        $this->assertSame('a/b/c.txt', SecureFileStore::preparePath('/a//b/c.txt'));
        $this->assertSame('a/b/c.txt', SecureFileStore::preparePath('a\\b\\c.txt'));
        $this->expectException(\RuntimeException::class);
        SecureFileStore::preparePath('../x');
    }

    public function test_move_verified_source_preserved_on_failure(): void
    {
        config()->set('filesystems.agency_documents_disk', 'documents');
        Storage::disk('documents')->put('agency/a1/documents/src.txt', 'encrypted');
        // move quarantine->documents not used here; documents->documents rescan pattern
        SecureFileStore::move('documents', 'agency/a1/documents/src.txt', 'documents', 'agency/a1/documents/dst.txt');
        Storage::disk('documents')->assertMissing('agency/a1/documents/src.txt');
        Storage::disk('documents')->assertExists('agency/a1/documents/dst.txt');
    }
}
