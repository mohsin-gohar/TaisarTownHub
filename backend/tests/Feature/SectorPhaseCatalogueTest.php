<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Sector;

/**
 * Phase → sector contract shared by the public catalogue, the admin editor,
 * agency registration and property create/update.
 *
 * The canonical backfill migration runs with every test database, so these
 * tests use the real seeded phases instead of inventing their own.
 */
class SectorPhaseCatalogueTest extends EnterpriseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Registration expects the production system role row.
        Role::create([
            'id' => 'role_agency_owner',
            'scope' => 'agency',
            'key' => 'agency_owner',
            'name' => 'Agency Owner',
            'is_system' => true,
            'permissions' => ['agency.view', 'properties.view', 'properties.create'],
        ]);
    }

    private function propertyPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Phase Sector Plot ' . substr(md5(uniqid('', true)), 0, 6),
            'pricePKR' => 12500000,
            'phase' => 'Phase 1',
            'sector' => 'Sector 70-D',
            'sizeSqYards' => 120,
            'description' => 'A test listing',
            'type' => 'Plot',
        ], $overrides);
    }

    private function registrationPayload(array $overrides = []): array
    {
        $suffix = substr(md5(uniqid('', true)), 0, 8);

        return array_merge([
            'name' => 'Phase Test Agency',
            'contactName' => 'Phase Test Owner',
            'email' => "phase-{$suffix}@example.test",
            'password' => 'Secret123!',
            'phone' => '03001234567',
        ], $overrides);
    }

    public function test_backfill_migration_assigns_only_the_authoritative_phases(): void
    {
        $this->assertSame('Phase 1', Sector::where('name', 'Sector 70-D')->value('phase'));
        $this->assertSame('Phase 1', Sector::where('name', 'Sector 30-A')->value('phase'));
        $this->assertSame('Phase 2', Sector::where('name', 'Sector 63')->value('phase'));
        $this->assertSame('Phase 2', Sector::where('name', 'Sector 64')->value('phase'));
        $this->assertSame('Phase 2', Sector::where('name', 'Sector 78')->value('phase'));
        $this->assertSame('Phase 3', Sector::where('name', 'Sector 84')->value('phase'));
        $this->assertSame('Phase 3', Sector::where('name', 'Sector 85')->value('phase'));

        // Sector 88 has no repository evidence for a phase: it must not be
        // seeded, and admins assign it once production is confirmed.
        $this->assertFalse(Sector::where('name', 'Sector 88')->exists());

        $this->assertSame(6, Sector::where('phase', 'Phase 1')->count());
        $this->assertSame(5, Sector::where('phase', 'Phase 2')->count());
        $this->assertSame(2, Sector::where('phase', 'Phase 3')->count());
    }

    public function test_public_catalogue_exposes_phase_metadata_and_counts(): void
    {
        $response = $this->getJson('/api/locations')->assertOk();

        $byName = collect($response->json('sectors'))->keyBy('name');
        $this->assertSame('Phase 1', $byName['Sector 70-D']['phase']);
        $this->assertSame('Phase 2', $byName['Sector 63']['phase']);
        $this->assertSame('Phase 3 / New Balloting', $byName['Sector 84']['phase_label']);
        $this->assertNull($byName->get('Sector 88'));

        $phases = collect($response->json('phases'))->keyBy('key');
        $this->assertSame(6, $phases['Phase 1']['sector_count']);
        $this->assertSame(5, $phases['Phase 2']['sector_count']);
        $this->assertSame(2, $phases['Phase 3']['sector_count']);
    }

    public function test_admin_catalogue_requires_permission_and_includes_inactive_sectors(): void
    {
        Sector::create([
            'id' => 'sec_inactive_test',
            'name' => 'Sector 99-Z',
            'slug' => 'sector-99-z',
            'phase' => 'Phase 1',
            'is_active' => false,
        ]);

        $this->getJson('/api/locations/admin')->assertStatus(401);

        [$agent] = $this->agencyUser(['properties.view']);
        $this->getJson('/api/locations/admin', $this->authHeaders($this->tokenFor($agent)))
            ->assertStatus(403);

        [$manager] = $this->agencyUser(['properties.view', 'properties.approve'], 'moderator');
        $response = $this->getJson('/api/locations/admin', $this->authHeaders($this->tokenFor($manager)))
            ->assertOk();

        $names = array_column($response->json('sectors'), 'name');
        $this->assertContains('Sector 99-Z', $names);
        $inactive = collect($response->json('sectors'))->firstWhere('name', 'Sector 99-Z');
        $this->assertFalse($inactive['is_active']);

        // The public catalogue must not expose the inactive sector.
        $publicNames = array_column($this->getJson('/api/locations')->json('sectors'), 'name');
        $this->assertNotContains('Sector 99-Z', $publicNames);
    }

    public function test_manager_can_create_update_and_deactivate_a_sector(): void
    {
        [$manager] = $this->agencyUser(['properties.view', 'properties.approve'], 'moderator');
        $headers = $this->authHeaders($this->tokenFor($manager));

        $this->postJson('/api/locations/sectors', [
            'name' => 'Sector 99',
            'phase' => 'Not A Phase',
        ], $headers)->assertStatus(422);

        $created = $this->postJson('/api/locations/sectors', [
            'name' => 'Sector 99',
            'phase' => 'Phase 2',
            'description' => 'Created by the phase catalogue test.',
        ], $headers)->assertCreated();

        $id = $created->json('sector.id');
        $this->assertSame('Phase 2', Sector::find($id)->phase);

        // Phase 3 / New Balloting is accepted and stored canonically.
        $this->postJson('/api/locations/sectors', [
            'name' => 'Sector 97',
            'phase' => 'Phase 3 / New Balloting',
        ], $headers)->assertCreated()
            ->assertJsonPath('sector.phase', 'Phase 3');

        $this->postJson('/api/locations/sectors', [
            'name' => 'sector 63',
            'phase' => 'Phase 2',
        ], $headers)->assertStatus(422);

        $this->patchJson("/api/locations/sectors/{$id}", [
            'name' => 'Sector 99-A',
            'phase' => 'Phase 3',
            'sort_order' => 7,
            'is_active' => false,
        ], $headers)->assertOk()
            ->assertJsonPath('sector.name', 'Sector 99-A')
            ->assertJsonPath('sector.phase', 'Phase 3')
            ->assertJsonPath('sector.is_active', false);

        $this->assertDatabaseHas('sectors', [
            'id' => $id,
            'name' => 'Sector 99-A',
            'phase' => 'Phase 3',
            'sort_order' => 7,
            'is_active' => false,
        ]);

        $this->patchJson("/api/locations/sectors/{$id}", [
            'phase' => 'Phase 9',
        ], $headers)->assertStatus(422);

        $this->patchJson("/api/locations/sectors/{$id}", [
            'name' => 'Sector 63',
        ], $headers)->assertStatus(422);
    }

    public function test_editing_an_unassigned_sector_preserves_its_null_phase(): void
    {
        [$manager] = $this->agencyUser(['properties.view', 'properties.approve'], 'moderator');
        $headers = $this->authHeaders($this->tokenFor($manager));

        Sector::create([
            'id' => 'sec_unassigned_edit',
            'name' => 'Sector 88-U',
            'slug' => 'sector-88-u',
            'phase' => null,
            'is_active' => true,
        ]);

        // The admin UI omits the phase when it is intentionally unassigned.
        $this->patchJson('/api/locations/sectors/sec_unassigned_edit', [
            'description' => 'Kept unassigned until production confirms the phase.',
            'sort_order' => 3,
        ], $headers)->assertOk()
            ->assertJsonPath('sector.phase', null)
            ->assertJsonPath('sector.description', 'Kept unassigned until production confirms the phase.');

        $this->assertNull(Sector::find('sec_unassigned_edit')->phase);

        // An explicit phase assignment still works and is stored canonically.
        $this->patchJson('/api/locations/sectors/sec_unassigned_edit', [
            'phase' => 'Phase 2',
        ], $headers)->assertOk()
            ->assertJsonPath('sector.phase', 'Phase 2');

        $this->assertSame('Phase 2', Sector::find('sec_unassigned_edit')->phase);
    }

    public function test_agency_registration_rejects_a_cross_phase_sector(): void
    {
        $this->postJson('/api/agency/register', $this->registrationPayload([
            'phase' => 'Phase 1',
            'sectorFocus' => 'Sector 63',
        ]))->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Selected sector does not belong to selected phase.');

        $this->postJson('/api/agency/register', $this->registrationPayload([
            'phase' => 'Phase 1',
            'sectorFocus' => 'Sector 70-D',
        ]))->assertCreated();

        $this->postJson('/api/agency/register', $this->registrationPayload([
            'phase' => 'Nonsense Phase',
            'sectorFocus' => 'Sector 70-D',
        ]))->assertStatus(422);

        // Legacy free-text focus remains accepted when no active sector matches
        // and there is no phase conflict.
        $this->postJson('/api/agency/register', $this->registrationPayload([
            'sectorFocus' => 'MDA Homes',
        ]))->assertStatus(422); // active catalogue exists, so unknown sectors are rejected
    }

    public function test_property_create_and_update_reject_cross_phase_sectors(): void
    {
        [$agent] = $this->agencyUser([
            'properties.view', 'properties.create', 'properties.update',
        ]);
        $headers = $this->authHeaders($this->tokenFor($agent));

        $this->postJson('/api/properties', $this->propertyPayload([
            'phase' => 'Phase 1',
            'sector' => 'Sector 63',
        ]), $headers)->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Selected sector does not belong to the selected phase.');

        $created = $this->postJson('/api/properties', $this->propertyPayload([
            'phase' => 'Phase 2',
            'sector' => 'Sector 63',
        ]), $headers)->assertCreated();

        $this->postJson('/api/properties', $this->propertyPayload([
            'phase' => 'Phase 1',
            'sector' => 'Sector 70-D',
        ]), $headers)->assertCreated();

        $this->postJson('/api/properties', $this->propertyPayload([
            'phase' => 'Phase 3 / New Balloting',
            'sector' => 'Sector 85',
        ]), $headers)->assertCreated()
            ->assertJsonPath('phase', 'Phase 3');

        // Updating only the phase must re-validate the existing sector.
        $this->patchJson('/api/properties/' . $created->json('id'), [
            'phase' => 'Phase 1',
        ], $headers)->assertStatus(422)
            ->assertJsonPath('errors.sector.0', 'Sector does not belong to selected phase.');

        // Deactivating a sector removes it from dropdowns but must not let a
        // crafted API request bypass the cross-phase guard.
        Sector::where('name', 'Sector 63')->update(['is_active' => false]);

        $this->postJson('/api/properties', $this->propertyPayload([
            'phase' => 'Phase 1',
            'sector' => 'Sector 63',
        ]), $headers)->assertStatus(422)
            ->assertJsonPath('errors.sector.0', 'Sector does not belong to selected phase.');
    }

    public function test_legacy_and_unassigned_sectors_cannot_be_proven_cross_phase(): void
    {
        [$agent] = $this->agencyUser(['properties.view', 'properties.create']);
        $headers = $this->authHeaders($this->tokenFor($agent));

        // Free-text sector that predates the catalogue: phase is still valid,
        // and the string is preserved instead of blocking historic workflows.
        $this->postJson('/api/properties', $this->propertyPayload([
            'phase' => 'Phase 1',
            'sector' => 'Legacy Address Block 9',
        ]), $headers)->assertCreated();

        // Sector 88 is deliberately unassigned by the migration; an admin must
        // confirm its phase, so it cannot be rejected as cross-phase yet.
        Sector::create([
            'id' => 'sec_88_unassigned',
            'name' => 'Sector 88',
            'slug' => 'sector-88',
            'phase' => null,
            'is_active' => true,
        ]);

        $this->postJson('/api/properties', $this->propertyPayload([
            'phase' => 'Phase 1',
            'sector' => 'Sector 88',
        ]), $headers)->assertCreated();
    }

    public function test_empty_active_catalogue_keeps_legacy_property_workflows_and_reports_empty_public_list(): void
    {
        Sector::query()->update(['is_active' => false]);

        $public = $this->getJson('/api/locations')->assertOk();
        $this->assertSame([], $public->json('sectors'));

        [$agent] = $this->agencyUser(['properties.view', 'properties.create']);
        $headers = $this->authHeaders($this->tokenFor($agent));

        // With no active catalogue the phase/sector pair cannot be proven
        // wrong, so the canonical phase is still enforced but the legacy string
        // is preserved (registrations and edits never break mid-migration).
        $this->postJson('/api/properties', $this->propertyPayload([
            'phase' => 'Phase 1',
            'sector' => 'Sector 70-D',
        ]), $headers)->assertCreated();

        $this->postJson('/api/properties', $this->propertyPayload([
            'phase' => 'Phase 9',
            'sector' => 'Sector 70-D',
        ]), $headers)->assertStatus(422);
    }
}
