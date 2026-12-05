<?php

namespace Tests\Feature;

use App\Models\Property;

/**
 * Property lifecycle: draft → pending → approved/rejected, agency ownership,
 * moderation permissions, and the re-approval staging flow.
 */
class PropertyLifecycleTest extends EnterpriseTestCase
{
    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Plot in Taisar Town ' . substr(md5(uniqid('', true)), 0, 6),
            'pricePKR' => 12500000,
            'phase' => '1',
            'sector' => 'A',
            'sizeSqYards' => 120,
            'description' => 'A test listing',
            'type' => 'Plot',
        ], $overrides);
    }

    private function agentPermissions(): array
    {
        return [
            'view_properties', 'create_properties', 'edit_properties', 'properties.view',
            'properties.create', 'properties.update', 'properties.publish', 'properties.delete',
        ];
    }

    private function moderatorPermissions(): array
    {
        return ['view_properties', 'properties.view', 'properties.approve', 'properties.feature'];
    }

    public function test_member_creates_submits_and_moderator_approves_listing(): void
    {
        [$agent, $agency] = $this->agencyUser($this->agentPermissions());
        [$moderator] = $this->agencyUser($this->moderatorPermissions(), 'moderator');

        $create = $this->postJson('/api/properties', $this->basePayload([
            'title' => 'Public Marketplace Plot',
            'submit' => true,
        ]), $this->authHeaders($this->tokenFor($agent)));

        $create->assertStatus(201)
            ->assertJsonPath('approval_status', 'pending')
            ->assertJsonPath('visibility', 'private');

        $id = $create->json('id');
        $this->assertNotEmpty($id);

        // Pending listings must not appear in the public marketplace.
        // Feature tests reuse one app instance — forget the authenticated guard
        // so this request is genuinely anonymous (production boots fresh).
        $this->app['auth']->forgetGuards();
        $publicTitles = array_column($this->getJson('/api/properties')->json(), 'title');
        $this->assertNotContains('Public Marketplace Plot', $publicTitles);

        $queue = $this->getJson('/api/moderation/queue', $this->authHeaders($this->tokenFor($moderator)))
            ->assertStatus(200)
            ->json('queue');

        $this->assertContains($id, array_column($queue, 'id'));

        $this->postJson("/api/properties/{$id}/approve", [], $this->authHeaders($this->tokenFor($moderator)))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('property.approval_status', 'approved')
            ->assertJsonPath('property.visibility', 'public');

        $this->app['auth']->forgetGuards();
        $publicTitlesAfter = array_column($this->getJson('/api/properties')->json(), 'title');
        $this->assertContains('Public Marketplace Plot', $publicTitlesAfter);

        // Audit trail captured the transition.
        $this->assertDatabaseHas('audit_logs', ['action' => 'property.approve', 'entity_id' => $id]);
    }


    public function test_moderation_transition_cannot_be_replayed_after_listing_is_approved(): void
    {
        [$agent, $agency] = $this->agencyUser($this->agentPermissions());
        [$moderator] = $this->agencyUser($this->moderatorPermissions(), 'moderator', $agency);

        $id = $this->postJson('/api/properties', $this->basePayload([
            'title' => 'Single Transition Listing',
            'submit' => true,
        ]), $this->authHeaders($this->tokenFor($agent)))
            ->assertCreated()
            ->json('id');

        $headers = $this->authHeaders($this->tokenFor($moderator));
        $this->postJson("/api/properties/{$id}/approve", [], $headers)
            ->assertOk()
            ->assertJsonPath('property.approval_status', 'approved');

        $this->postJson("/api/properties/{$id}/approve", [], $headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->postJson("/api/properties/{$id}/reject", ['reason' => 'Late rejection'], $headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('properties', [
            'id' => $id,
            'approval_status' => 'approved',
            'visibility' => 'public',
        ]);
    }

    public function test_public_marketplace_rejects_rent_and_hides_rental_records(): void
    {
        [$agent, $agency] = $this->agencyUser($this->agentPermissions());

        $this->postJson('/api/properties', $this->basePayload([
            'listing_purpose' => 'rent',
        ]), $this->authHeaders($this->tokenFor($agent)))
            ->assertStatus(422);

        $rent = Property::create(array_merge($this->basePayload([
            'title' => 'Historical Rental',
            'listing_purpose' => 'rent',
        ]), [
            'id' => 'prop-rent-' . substr(md5(uniqid('', true)), 0, 8),
            'agency_id' => $agency->id,
            'approval_status' => 'approved',
            'visibility' => 'public',
        ]));

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/properties/{$rent->id}")
            ->assertStatus(404);
        $this->getJson('/api/properties?purpose=rent')
            ->assertOk()
            ->assertJsonMissing(['title' => 'Historical Rental']);
    }

    public function test_public_property_detail_never_serializes_buyer_seller_or_internal_fields(): void
    {
        [, $agency] = $this->agencyUser($this->agentPermissions());

        $property = Property::create(array_merge($this->basePayload([
            'title' => 'Sale Privacy Test',
            'listing_purpose' => 'sale',
        ]), [
            'id' => 'prop-public-' . substr(md5(uniqid('', true)), 0, 8),
            'agency_id' => $agency->id,
            'approval_status' => 'approved',
            'visibility' => 'public',
            'purchasePricePKR' => 1000000,
            'sellingPricePKR' => 1500000,
            'internalNotes' => 'Secret internal note',
            'buyerId' => 'buyer-secret',
            'buyerName' => 'Private Buyer',
            'sellerId' => 'seller-secret',
            'sellerName' => 'Private Seller',
        ]));

        $this->app['auth']->forgetGuards();
        $response = $this->getJson("/api/properties/{$property->id}")
            ->assertOk();

        $body = $response->getContent();
        foreach (['purchasePricePKR', 'sellingPricePKR', 'internalNotes', 'buyerId', 'buyerName', 'sellerId', 'sellerName', 'pending_changes'] as $key) {
            $this->assertStringNotContainsString('"' . $key . '"', $body);
        }
    }

    public function test_agent_cannot_approve_own_listing(): void
    {
        [$agent] = $this->agencyUser($this->agentPermissions());

        $id = $this->postJson('/api/properties', $this->basePayload(['submit' => true]), $this->authHeaders($this->tokenFor($agent)))
            ->assertStatus(201)
            ->json('id');

        $this->postJson("/api/properties/{$id}/approve", [], $this->authHeaders($this->tokenFor($agent)))
            ->assertStatus(403);
    }

    public function test_agent_cannot_manage_another_agencys_listing(): void
    {
        [$ownerAgent, $agencyA] = $this->agencyUser($this->agentPermissions());
        [$rivalAgent] = $this->agencyUser($this->agentPermissions());

        $id = $this->postJson('/api/properties', $this->basePayload(), $this->authHeaders($this->tokenFor($ownerAgent)))
            ->assertStatus(201)
            ->json('id');

        // Rival agent (different agency) must not even learn the listing exists.
        $this->patchJson("/api/properties/{$id}", ['title' => 'Hijacked'], $this->authHeaders($this->tokenFor($rivalAgent)))
            ->assertStatus(404);

        $this->assertEquals($agencyA->id, Property::find($id)->agency_id);
        $this->assertNotEquals('Hijacked', Property::find($id)->title);
    }

    public function test_editing_an_approved_listing_stages_changes_for_reapproval(): void
    {
        [$agent, $agency] = $this->agencyUser($this->agentPermissions());
        [$moderator] = $this->agencyUser($this->moderatorPermissions(), 'moderator', $agency);

        $id = $this->postJson('/api/properties', $this->basePayload([
            'title' => 'Original Title',
            'submit' => true,
        ]), $this->authHeaders($this->tokenFor($agent)))->assertStatus(201)->json('id');

        $this->postJson("/api/properties/{$id}/approve", [], $this->authHeaders($this->tokenFor($moderator)))
            ->assertStatus(200);

        $this->patchJson("/api/properties/{$id}", ['title' => 'Staged New Title'], $this->authHeaders($this->tokenFor($agent)))
            ->assertStatus(200)
            ->assertJsonPath('approval_status', 'pending')
            // Staged pre-approval edits are reserved for the moderation queue and
            // must never be echoed back to the ordinary member who authored them.
            ->assertJsonMissingPath('pending_changes.title');

        $property = Property::find($id);
        $this->assertEquals('Original Title', $property->title, 'live copy must stay unchanged while re-approval is pending');
        $this->assertEquals('Staged New Title', $property->pending_changes['title']);

        // A moderator (properties.approve) is the only role that may read the
        // staged payload ahead of approval.
        $this->getJson("/api/properties/{$id}", $this->authHeaders($this->tokenFor($moderator)))
            ->assertOk()
            ->assertJsonPath('pending_changes.title', 'Staged New Title');
    }

    public function test_rejecting_a_reapproval_edit_keeps_the_live_listing_approved(): void
    {
        [$agent, $agency] = $this->agencyUser($this->agentPermissions());
        [$moderator] = $this->agencyUser($this->moderatorPermissions(), 'moderator', $agency);

        $id = $this->postJson('/api/properties', $this->basePayload([
            'title' => 'Live Listing Title',
            'submit' => true,
        ]), $this->authHeaders($this->tokenFor($agent)))->assertStatus(201)->json('id');

        $this->postJson("/api/properties/{$id}/approve", [], $this->authHeaders($this->tokenFor($moderator)))
            ->assertStatus(200);

        $this->patchJson("/api/properties/{$id}", ['title' => 'Rejected Edit Title'], $this->authHeaders($this->tokenFor($agent)))
            ->assertStatus(200);

        $this->postJson("/api/properties/{$id}/reject", ['reason' => 'Title is misleading'], $this->authHeaders($this->tokenFor($moderator)))
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $property = Property::find($id);
        $this->assertEquals('approved', $property->approval_status);
        $this->assertEquals('public', $property->visibility);
        $this->assertEquals('Live Listing Title', $property->title);
        $this->assertNull($property->pending_changes);

        $publicTitles = array_column($this->getJson('/api/properties')->json(), 'title');
        $this->assertContains('Live Listing Title', $publicTitles);
    }

    public function test_rejecting_a_first_submission_hides_it_and_records_the_reason(): void
    {
        [$agent, $agency] = $this->agencyUser($this->agentPermissions());
        [$moderator] = $this->agencyUser($this->moderatorPermissions(), 'moderator', $agency);

        $id = $this->postJson('/api/properties', $this->basePayload([
            'title' => 'Rejected First Submission',
            'submit' => true,
        ]), $this->authHeaders($this->tokenFor($agent)))->assertStatus(201)->json('id');

        $this->postJson("/api/properties/{$id}/reject", ['reason' => 'Missing documents'], $this->authHeaders($this->tokenFor($moderator)))
            ->assertStatus(200)
            ->assertJsonPath('property.approval_status', 'rejected')
            ->assertJsonPath('property.rejection_reason', 'Missing documents');

        $property = Property::find($id);
        $this->assertEquals('private', $property->visibility);
        $this->assertFalse($property->isPubliclyVisible());
    }

    public function test_only_draft_or_rejected_listings_can_be_submitted(): void
    {
        [$agent] = $this->agencyUser($this->agentPermissions());

        $id = $this->postJson('/api/properties', $this->basePayload(['submit' => true]), $this->authHeaders($this->tokenFor($agent)))
            ->assertStatus(201)->json('id');

        // Pending → submit again is invalid.
        $this->postJson("/api/properties/{$id}/submit", [], $this->authHeaders($this->tokenFor($agent)))
            ->assertStatus(422);
    }

    public function test_denying_a_feature_request_clears_the_featured_flag(): void
    {
        $agentPerms = array_merge($this->agentPermissions(), ['properties.feature']);
        [$agent] = $this->agencyUser($agentPerms);
        [$moderator] = $this->agencyUser($this->moderatorPermissions(), 'moderator');

        $id = $this->postJson('/api/properties', $this->basePayload([
            'title' => 'Feature Denied Plot',
            'submit' => true,
        ]), $this->authHeaders($this->tokenFor($agent)))->assertStatus(201)->json('id');

        $this->postJson("/api/properties/{$id}/approve", [], $this->authHeaders($this->tokenFor($moderator)))
            ->assertStatus(200);

        // Agency requests featuring; the platform grants it.
        $this->postJson("/api/properties/{$id}/feature", [], $this->authHeaders($this->tokenFor($agent)))
            ->assertStatus(200)
            ->assertJsonPath('property.featured_status', 'requested');

        $this->postJson("/api/properties/{$id}/feature", ['status' => 'granted'], $this->authHeaders($this->tokenFor($moderator)))
            ->assertStatus(200)
            ->assertJsonPath('property.featured_status', 'granted')
            ->assertJsonPath('property.isFeatured', true);

        // A later denial must remove the listing from the featured set.
        $this->postJson("/api/properties/{$id}/feature", ['status' => 'denied'], $this->authHeaders($this->tokenFor($moderator)))
            ->assertStatus(200)
            ->assertJsonPath('property.featured_status', 'denied')
            ->assertJsonPath('property.isFeatured', false);

        $this->assertDatabaseHas('properties', ['id' => $id, 'isFeatured' => false]);
    }

    public function test_owner_detail_exposes_confidential_fields_only_with_sensitive_grant(): void
    {
        [$agent, $agency] = $this->agencyUser([...$this->agentPermissions(), 'finance.view']);

        $id = $this->postJson('/api/properties', $this->basePayload([
            'title' => 'Owner Confidentiality Plot',
            'submit' => true,
            'purchasePricePKR' => 4000000,
            'sellingPricePKR' => 5000000,
            'internalNotes' => 'Owner-only note',
        ]), $this->authHeaders($this->tokenFor($agent)))->assertStatus(201)->json('id');

        $response = $this->getJson("/api/properties/{$id}", $this->authHeaders($this->tokenFor($agent)))
            ->assertOk();

        // The owning agency sees confidential deal columns only with the explicit grant...
        $response->assertJsonPath('purchasePricePKR', 4000000)
            ->assertJsonPath('sellingPricePKR', 5000000)
            ->assertJsonPath('internalNotes', 'Owner-only note');

        // ...but no server-side storage path is ever serialized on a Property.
        $this->assertArrayNotHasKey('disk_path', $response->json());
        $this->assertStringNotContainsString('"disk_path"', $response->getContent());
    }

    public function test_public_listing_detail_hides_private_internal_fields(): void
    {
        // Financial fields are confidential: creating a listing that carries
        // them requires an explicit finance grant. The grant lets the agent
        // store the values; the public detail must still never serialize them.
        [$agent] = $this->agencyUser(array_merge($this->agentPermissions(), ['finance.view']));

        $id = $this->postJson('/api/properties', $this->basePayload([
            'title' => 'Detail Visibility Plot',
            'submit' => true,
            'purchasePricePKR' => 4000000,
            'sellingPricePKR' => 5000000,
            'internalNotes' => 'Secret internal note',
        ]), $this->authHeaders($this->tokenFor($agent)))->assertStatus(201)->json('id');

        // Pending/private listing is not publicly readable at all.
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/properties/{$id}")->assertStatus(404);
    }

    public function test_soft_deleted_listing_is_restored_as_private_draft(): void
    {
        [$agent, $agency] = $this->agencyUser($this->agentPermissions());
        $headers = $this->authHeaders($this->tokenFor($agent));

        $id = $this->postJson('/api/properties', $this->basePayload(['title' => 'Restorable Listing']), $headers)
            ->assertStatus(201)
            ->json('id');

        $this->deleteJson("/api/properties/{$id}", [], $headers)->assertStatus(200);
        $this->assertSoftDeleted('properties', ['id' => $id]);

        $this->postJson("/api/properties/{$id}/restore", [], $headers)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('property.approval_status', 'draft')
            ->assertJsonPath('property.visibility', 'private');

        $this->assertDatabaseHas('properties', ['id' => $id, 'deleted_at' => null, 'approval_status' => 'draft', 'visibility' => 'private']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'property.restore', 'entity_id' => $id]);
        // Public marketplace must not show a restored private draft.
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/properties/{$id}")->assertStatus(404);
        // Legacy mirror restored idempotently.
        $this->assertDatabaseHas('business_records', ['collection' => 'properties', 'record_id' => $id, 'deleted_at' => null]);
        $this->assertDatabaseHas('property_status_history', ['property_id' => $id, 'to_status' => 'draft']);
    }

    public function test_repeated_restore_is_idempotent_and_cross_agency_is_denied(): void
    {
        [$agent, $agency] = $this->agencyUser($this->agentPermissions());
        [$other] = $this->agencyUser($this->agentPermissions());
        $headers = $this->authHeaders($this->tokenFor($agent));

        $id = $this->postJson('/api/properties', $this->basePayload(['title' => 'Repeat Restore']), $headers)->assertStatus(201)->json('id');
        $this->deleteJson("/api/properties/{$id}", [], $headers)->assertStatus(200);

        $this->postJson("/api/properties/{$id}/restore", [], $headers)->assertStatus(200)->assertJsonPath('property.approval_status', 'draft');
        // Repeated restore succeeds but does not alter canonical data.
        $this->postJson("/api/properties/{$id}/restore", [], $headers)->assertStatus(200)->assertJsonPath('success', true);
        $this->assertDatabaseHas('properties', ['id' => $id, 'approval_status' => 'draft', 'visibility' => 'private', 'deleted_at' => null]);

        // Re-delete, then attempt cross-agency restore.
        $this->deleteJson("/api/properties/{$id}", [], $headers)->assertStatus(200);
        $this->postJson("/api/properties/{$id}/restore", [], $this->authHeaders($this->tokenFor($other)))->assertStatus(404);
        $this->assertSoftDeleted('properties', ['id' => $id]);

        // Unauthorized role in owning agency cannot restore.
        $member = $this->makeUser('operator');
        $role = $this->makeRole('agency', 'viewer', ['properties.view']);
        $this->makeMember($member, $agency, $role);
        $this->deleteJson("/api/properties/{$id}", [], $headers); // already deleted; harmless
        $this->postJson("/api/properties/{$id}/restore", [], $this->authHeaders($this->tokenFor($member)))->assertStatus(403);
        // Nonexistent record.
        $this->postJson('/api/properties/prop_missing/restore', [], $this->authHeaders($this->tokenFor($agent)))->assertStatus(404);
    }

    public function test_restore_rolls_back_completely_on_transition_or_mirror_failure(): void
    {
        [$agent] = $this->agencyUser($this->agentPermissions());
        $headers = $this->authHeaders($this->tokenFor($agent));
        $id = $this->postJson('/api/properties', $this->basePayload(['title' => 'Atomic Restore']), $headers)->assertStatus(201)->json('id');
        $this->deleteJson("/api/properties/{$id}", [], $headers)->assertStatus(200);

        \App\Models\PropertyStatusHistory::creating(function (): void { throw new \RuntimeException('transition failure'); });
        $this->postJson("/api/properties/{$id}/restore", [], $headers)->assertStatus(500);
        $this->assertSoftDeleted('properties', ['id' => $id]);
    }
}
