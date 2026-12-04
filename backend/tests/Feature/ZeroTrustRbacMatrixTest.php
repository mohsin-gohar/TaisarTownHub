<?php

namespace Tests\Feature;

use App\Support\Permissions;
use App\Support\RolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;


/**
 * Zero-trust RBAC matrix regression. Backend authorization is authoritative;
 * correct role + incorrect role + unauthenticated + suspended + cross-agency
 * are tested on sensitive operations. No production data.
 */
class ZeroTrustRbacMatrixTest extends EnterpriseTestCase
{

    public function test_super_admin_has_platform_superset_and_unknown_has_no_grants(): void
    {
        $this->seedPlatformRole('super_admin');
        $super = $this->makeUser('super_admin');
        $all = Permissions::allKeys();

        $granted = $super->permissionsFor();
        foreach ($all as $key) {
            $this->assertTrue($super->hasPermission($key), "super_admin missing {$key}");
            $this->assertContains($key, $granted);
        }

        $unknown = $this->makeUser('definitely-not-a-role');
        $this->assertSame([], $unknown->permissionsFor());
        $this->assertFalse($unknown->hasPermission('admin.manage_users'));
        $this->assertFalse($unknown->isSuperAdmin());

        // Unknown legacy roles don't become admin; backend has no grants.
        $this->assertNotEmpty(RolePermissions::forRole('definitely-not-a-role')); // legacy display fallback
        $this->assertFalse($unknown->hasPermission('view_properties'));
    }

    public function test_agency_roles_have_no_platform_admin_and_no_cross_agency_permissions(): void
    {
        foreach (Permissions::AGENCY_ROLE_GRANTS as $roleKey => $base) {
            $grants = Permissions::agencyRoleGrants($roleKey);
            foreach ($grants as $grant) {
                $this->assertStringStartsNotWith('admin.', $grant, "{$roleKey} granted platform {$grant}");
                $this->assertNotContains('admin.manage_users', [$grant]);
            }
            $this->assertNotContains('properties.approve', $grants, "{$roleKey} must not approve listings");
        }

        // Platform keys can't be granted to agency roles.
        $assignable = Permissions::agencyAssignable();
        foreach (Permissions::CATALOG as $key => [$label, $group, $isPlatform]) {
            if ($isPlatform) {
                $this->assertNotContains($key, $assignable);
            }
        }
    }

    public function test_sensitive_operations_are_permission_gated_for_every_agency_role(): void
    {
        $roleKeys = array_keys(Permissions::AGENCY_ROLE_GRANTS);

        foreach ($roleKeys as $roleKey) {
            // ---- correct + incorrect role pairs per operation ----
            [$user, $agency, $role] = $this->agencyUser(Permissions::agencyRoleGrants($roleKey), $roleKey);
            $headers = $this->authHeaders($this->tokenFor($user));

            // Read own agency: every seeded agency role has agency.view.
            $profile = $this->getJson('/api/agency/profile', $headers);
            if (!$profile->isOk()) { fwrite(STDERR, "DEBUG role={$roleKey} status={$profile->getStatusCode()} body=".substr($profile->getContent(), 0, 400)."\n"); }
            $this->assertTrue($profile->isOk(), "role {$roleKey} body=".substr($profile->getContent(), 0, 300));

            // Wrong/insufficient role can't update profile.
            if (!in_array('agency.update', Permissions::agencyRoleGrants($roleKey), true)) {
                $this->putJson('/api/agency/profile', ['name' => 'Escalated'], $headers)->assertForbidden("role {$roleKey}");
            }

            // Platform admin always denied for agency roles.
            $this->getJson('/api/admin/users', $headers)->assertForbidden();
            $this->patchJson('/api/admin/agencies/'.$agency->id.'/status', ['status' => 'active'], $headers)->assertForbidden();
            $this->patchJson('/api/admin/agencies/'.$agency->id.'/storage-quota', ['limit_bytes' => 99999999, 'is_unlimited' => true], $headers)->assertForbidden();
            $this->postJson('/api/properties/any-id/approve', [], $headers)->assertForbidden();
            $this->getJson('/api/agency/documents/storage-usage', $headers); // no assert status; only permission below
            // Cross-agency header can't expand permissions.
            $this->getJson('/api/agency/profile', $headers + ['X-Agency-Id' => 'agy_definitely_not_mine'])
                ->assertForbidden();
        }

        // Unknown agency role + no permissions.
        [$unknown] = $this->agencyUser([], 'unknown-role');
        $uh = $this->authHeaders($this->tokenFor($unknown));
        $this->getJson('/api/admin/users', $uh)->assertForbidden();
        $this->postJson('/api/agency/members/invite', ['email' => 'x@example.test', 'role_id' => 'role_agency_owner'], $uh)->assertForbidden();

        // Suspended user with token is denied by workspaceAccess; invalid token 401.
        $suspended = $this->makeUser('super_admin', ['status' => 'suspended']);
        $this->seedPlatformRole('super_admin');
        $this->withHeaders($this->authHeaders($this->tokenFor($suspended)))->getJson('/api/admin/users')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer invalid-token'])->getJson('/api/admin/users')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->asGuest();
        $this->getJson('/api/admin/users')->assertUnauthorized();
    }

    public function test_dealer_operator_and_other_legacy_roles_are_not_admin(): void
    {
        foreach (['dealer', 'operator', 'manager', 'admin', 'moderator', 'support', 'agent', 'viewer', 'unknown'] as $role) {
            $user = $this->makeUser($role);
            // `manager`/`operator`/`admin`/`moderator`/`support` may be platform
            // users, but none can create Super Admin; agency membership removed.
            $this->assertFalse($user->isSuperAdmin(), $role);
            if ($role !== 'super_admin') {
                $this->assertFalse($user->hasPermission('admin.manage_platform_settings'), $role);
            }
        }

        $this->seedPlatformRole('admin');
        $admin = $this->makeUser('admin');
        // But admin can never assign Super Admin (controller) and not manage platform settings.
        $this->assertFalse($admin->hasPermission('admin.manage_platform_settings'));
        $this->assertFalse($admin->isSuperAdmin());
    }
}
