<?php

namespace Tests\Feature;

use App\Models\User;
use DateTimeImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use KMJ\MainPlatform\Catalog\Services\ProductCatalog;
use KMJ\MainPlatform\Entitlements\Models\EntitlementPolicy;
use KMJ\MainPlatform\Entitlements\Services\EntitlementIssuer;
use KMJ\MainPlatform\Entitlements\Services\EntitlementPolicyRegistry;
use KMJ\MainPlatform\Entitlements\Services\EntitlementRevoker;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class AuthorityCoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_product_and_entitlement_form_an_idempotent_authority_chain(): void
    {
        $user = User::factory()->create();

        $organization = app(OrganizationCreator::class)->create('KMJ Sandbox Organization', $user->id);
        $product = app(ProductCatalog::class)->ensureSandboxProduct('kmj-sandbox', 'KMJ Sandbox Product');
        $policy = app(EntitlementPolicyRegistry::class)->ensure(
            $product->getKey(),
            'sandbox.default',
            'sandbox.product.access',
        );

        $issuer = app(EntitlementIssuer::class);
        $first = $issuer->issue($organization->getKey(), $policy, 'test-request-001');
        $retry = $issuer->issue($organization->getKey(), $policy, 'test-request-001');

        $this->assertSame($first->getKey(), $retry->getKey());
        $this->assertDatabaseHas('organization_memberships', [
            'organization_id' => $organization->getKey(),
            'user_id' => $user->id,
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('entitlements', [
            'id' => $first->getKey(),
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'policy_id' => $policy->getKey(),
            'capability' => 'sandbox.product.access',
            'status' => 'active',
        ]);
        $this->assertDatabaseCount('entitlement_ledger', 1);
        $this->assertDatabaseHas('entitlement_ledger', [
            'entitlement_id' => $first->getKey(),
            'organization_id' => $organization->getKey(),
            'event_type' => 'entitlement.issued',
        ]);
    }

    public function test_entitlement_revocation_is_idempotent_and_audited(): void
    {
        $user = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Revocation Organization', $user->id);
        $product = app(ProductCatalog::class)->ensureSandboxProduct('revocation-sandbox', 'Revocation Sandbox');
        $policy = app(EntitlementPolicyRegistry::class)->ensure(
            $product->getKey(),
            'sandbox.revocation',
            'sandbox.product.access',
        );
        $entitlement = app(EntitlementIssuer::class)->issue(
            $organization->getKey(),
            $policy,
            'test-request-revocation',
        );

        $revoker = app(EntitlementRevoker::class);
        $first = $revoker->revoke($entitlement->getKey());
        $retry = $revoker->revoke($entitlement->getKey());

        $this->assertSame($first->getKey(), $retry->getKey());
        $this->assertSame('revoked', $retry->status);
        $this->assertNotNull($retry->ends_at);
        $this->assertDatabaseCount('entitlement_ledger', 2);
        $this->assertDatabaseHas('entitlement_ledger', [
            'entitlement_id' => $entitlement->getKey(),
            'organization_id' => $organization->getKey(),
            'event_type' => 'entitlement.revoked',
        ]);
    }

    public function test_explicit_entitlement_term_preserves_instants_and_rejects_changed_replay(): void
    {
        $user = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Term Buyer', $user->id);
        $product = app(ProductCatalog::class)->ensureSandboxProduct('term-sandbox', 'Term Sandbox');
        $policy = app(EntitlementPolicyRegistry::class)->ensure($product->getKey(), 'sandbox.term', 'sandbox.product.access');
        $issuer = app(EntitlementIssuer::class);
        $start = new DateTimeImmutable('2027-01-31T12:00:00+05:30');
        $end = new DateTimeImmutable('2027-02-28T12:00:00+05:30');
        $first = $issuer->issueForTerm($organization->getKey(), $policy, 'term-request', $start, $end);
        $retry = $issuer->issueForTerm($organization->getKey(), $policy, 'term-request', $start, $end);

        $this->assertSame($first->getKey(), $retry->getKey());
        $this->assertSame($start->getTimestamp(), $retry->starts_at->getTimestamp());
        $this->assertSame($end->getTimestamp(), $retry->ends_at->getTimestamp());
        $this->assertDatabaseCount('entitlements', 1);
        $this->assertDatabaseCount('entitlement_ledger', 1);

        $this->expectException(DomainException::class);
        $issuer->issueForTerm($organization->getKey(), $policy, 'term-request', $start, $end->modify('+1 day'));
    }

    public function test_revoked_term_cannot_be_replayed_as_active(): void
    {
        $user = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Term Revocation Buyer', $user->id);
        $product = app(ProductCatalog::class)->ensureSandboxProduct('term-revoke', 'Term Revocation');
        $policy = app(EntitlementPolicyRegistry::class)->ensure($product->getKey(), 'sandbox.term.revoke', 'sandbox.product.access');
        $issuer = app(EntitlementIssuer::class);
        $start = new DateTimeImmutable('2027-01-31T06:30:00Z');
        $end = $start->modify('+30 days');
        $first = $issuer->issueForTerm($organization->getKey(), $policy, 'term-revoke-request', $start, $end);
        app(EntitlementRevoker::class)->revoke($first->getKey());

        $this->expectException(DomainException::class);
        $issuer->issueForTerm($organization->getKey(), $policy, 'term-revoke-request', $start, $end);
    }

    public function test_inactive_policy_cannot_issue_an_entitlement(): void
    {
        $user = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Blocked Organization', $user->id);
        $product = app(ProductCatalog::class)->ensureSandboxProduct('blocked-sandbox', 'Blocked Sandbox');

        $policy = EntitlementPolicy::query()->create([
            'product_id' => $product->getKey(),
            'code' => 'sandbox.blocked',
            'capability' => 'sandbox.product.access',
            'status' => 'disabled',
        ]);

        $this->expectException(DomainException::class);

        app(EntitlementIssuer::class)->issue($organization->getKey(), $policy, 'test-request-blocked');
    }
}
