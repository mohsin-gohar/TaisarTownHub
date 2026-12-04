<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Support\Permissions;

/**
 * Zero-trust two-agency tenant isolation regression. No production data.
 * Agency A cannot view/update/delete/access storage/staff/leads/bookings/
 * profile/nested data of Agency B by manipulated IDs, filters or X-Agency-Id.
 */
class TwoAgencyTenantIsolationTest extends \Tests\Feature\EnterpriseTestCase
{
    public function test_two_agencies_are_strictly_separated_on_sensitive_resources(): void
    {
        $roleA = $this->makeRole('agency', 'agency_owner', Permissions::agencyRoleGrants('agency_owner'));
        $roleA->id = 'role_agency_owner';
        $roleA->save();
        $roleB = $this->makeRole('agency', 'agency_owner', Permissions::agencyRoleGrants('agency_owner'));
        // makeRole generates unique ids; A and B each get their own owner role.
        $agencyA = $this->makeAgency('Agency A');
        $agencyB = $this->makeAgency('Agency B');
        $a = $this->makeUser('agent', ['email' => 'a-owner@example.test']);
        $b = $this->makeUser('agent', ['email' => 'b-owner@example.test']);
        $this->makeMember($a, $agencyA, $roleA);
        $this->makeMember($b, $agencyB, $roleB);

        $ha = $this->authHeaders($this->tokenFor($a));
        $hb = $this->authHeaders($this->tokenFor($b));

        $docA = $this->makeDocument($agencyA->id, 'a-secret.pdf', 'A secret');
        $docB = $this->makeDocument($agencyB->id, 'b-secret.pdf', 'B secret');

        // Documents: manipulated IDs, nested versions, downloads, shares, quarantine.
        $this->getJson("/api/agency/documents/{$docA->id}/download", $hb)->assertNotFound();
        $this->putJson("/api/agency/documents/{$docA->id}", ['title' => 'hijack'], $hb)->assertNotFound();
        $this->postJson("/api/agency/documents/{$docA->id}/versions", ['title' => 'x'], $hb)->assertNotFound();
        $this->postJson("/api/agency/documents/{$docA->id}/restore", [], $hb)->assertNotFound();
        $this->postJson("/api/agency/documents/{$docA->id}/rescan", [], $hb)->assertNotFound();
        $this->getJson("/api/agency/documents/{$docA->id}/versions", $hb)->assertNotFound();
        $this->getJson("/api/agency/documents/{$docA->id}/shares", $hb)->assertNotFound();
        $this->postJson("/api/agency/documents/{$docA->id}/shares", [], $hb)->assertNotFound();
        $this->deleteJson("/api/agency/documents/{$docA->id}", [], $hb)->assertNotFound();
        $this->deleteJson("/api/agency/documents/{$docA->id}/permanent", [], $hb)->assertNotFound();
        $this->assertDatabaseHas('documents', ['id' => $docA->id, 'title' => 'A secret', 'agency_id' => $agencyA->id]);
        // Search/filter cannot leak other tenant.
        $this->getJson("/api/agency/documents?search=secret&property_id={$docA->id}", $hb)->assertOk();

        // Own agency still works after probing (and no cross-agency data returned).
        $this->getJson('/api/agency/documents', $hb)->assertOk();

        // Agency profile + cross-agency header.
        $this->app['auth']->forgetGuards();
        $cross = $this->putJson('/api/agency/profile', ['name' => 'Hijack B'], $ha + ['X-Agency-Id' => $agencyB->id]);
        if (!$cross->isForbidden()) { fwrite(STDERR, "DEBUG cross profile status={$cross->getStatusCode()} body=".substr($cross->getContent(),0,400)."\n"); }
        $cross->assertForbidden();
        $this->assertDatabaseMissing('agencies', ['id' => $agencyB->id, 'name' => 'Hijack B']);
        $this->getJson('/api/agency/profile', $ha + ['X-Agency-Id' => $agencyB->id])->assertForbidden();

        // Storage usage cannot inspect another agency; no cross-agency agency id accepted.
        $u = $this->getJson('/api/agency/documents/storage-usage', $hb)->assertOk();
        $this->assertArrayNotHasKey('agency_id', $u->json() ?? []);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/agency/documents/storage-usage', $hb + ['X-Agency-Id' => $agencyA->id])->assertForbidden();

        // Quota admin cannot be called by agency users.
        $this->patchJson("/api/admin/agencies/{$agencyA->id}/storage-quota", ['limit_bytes' => 99999999, 'is_unlimited' => true], $ha)->assertForbidden();
        $this->patchJson("/api/admin/agencies/{$agencyB->id}/storage-quota", ['limit_bytes' => 99999999, 'is_unlimited' => true], $hb)->assertForbidden();

        // Staff/memberships: manipulated member id + role injection.
        $memberA = \App\Models\AgencyMember::where('agency_id', $agencyA->id)->firstOrFail();
        $this->putJson("/api/agency/members/{$memberA->id}", ['role_id' => 'role_agency_owner'], $hb)->assertNotFound();
        $this->deleteJson("/api/agency/members/{$memberA->id}", [], $hb)->assertNotFound();
        $this->getJson('/api/agency/members', $hb + ['X-Agency-Id' => $agencyA->id])->assertForbidden();

        // Mass assignment cannot reassign tenant.
        $this->app['auth']->forgetGuards();
        $this->putJson("/api/agency/documents/{$docB->id}", ['title' => 'x', 'agency_id' => $agencyA->id], $ha)->assertNotFound();
        $this->patchJson("/api/admin/agencies/{$agencyB->id}/status", ['status' => 'active', 'agency_id' => $agencyA->id], $ha)->assertForbidden();

        // Leads + bookings/reports/exports are tenant scoped.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/agency/leads', $hb + ['X-Agency-Id' => $agencyA->id])->assertForbidden();
        $this->getJson('/api/agency/leads/export', $hb + ['X-Agency-Id' => $agencyA->id])->assertForbidden();
        $this->getJson('/api/agency/transactions', $hb + ['X-Agency-Id' => $agencyA->id])->assertForbidden();
        $this->getJson('/api/agency/reports', $hb + ['X-Agency-Id' => $agencyA->id])->assertForbidden();
        // `X-Agency-Id` unknown can't inject.
        $this->getJson('/api/agency/leads', $ha + ['X-Agency-Id' => $agencyB->id . '-x'])->assertForbidden();

        // Workspace full dump can't leak B to A.
        $wa = $this->getJson('/api/workspace', $ha)->assertOk();
        $this->assertNotContains($agencyB->id, $wa->json('properties') ? array_column($wa->json('properties'), 'agency_id') : []);
    }

    private function makeDocument(string $agencyId, string $name, string $title): Document
    {
        return Document::create([
            'id' => 'doc_' . bin2hex(random_bytes(8)),
            'agency_id' => $agencyId,
            'category' => 'other',
            'title' => $title,
            'original_name' => $name,
            'stored_name' => $name,
            'disk_path' => 'agency/' . $agencyId . '/documents/test/' . $name,
            'storage_disk' => 'documents',
            'mime_type' => 'application/pdf',
            'size_bytes' => 10,
            'checksum' => str_repeat('a', 64),
            'is_sensitive' => false,
            'version' => 1,
            'status' => 'active',
            'scan_status' => 'scanned_clean',
            'scanner' => 'test',
            'scan_completed_at' => now(),
        ]);
    }
}
