<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Licensing\Kslp\KslpDeveloperKeys;
use App\Services\Licensing\Kslp\KslpIssuerSubscriptionAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class KslpDeveloperDirectoryPaginationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config()->set('services.kmj_developer_licensing.enabled', true);
    }

    /** @return array{User, string, string} */
    private function issuer(string $name, string $code = 'VENDOR.DIRECTORY'): array
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post('/organizations', ['name' => $name]);
        $organizationId = (string) DB::table('organization_memberships')
            ->where('user_id', $owner->id)->value('organization_id');
        app(KslpIssuerSubscriptionAuthority::class)
            ->subscribe($organizationId, 'professional', 3, 80);
        $product = app(KslpIssuerSubscriptionAuthority::class)
            ->registerProduct($organizationId, $code, 'Directory App');

        return [$owner, $organizationId, (string) $product['id']];
    }

    public function test_directory_enforces_password_tenant_scope_and_masked_no_store_json(): void
    {
        [$owner, $organizationId, $productId] = $this->issuer('Directory First Company');
        $issued = app(KslpDeveloperKeys::class)->issue(
            $organizationId, 'VENDOR.DIRECTORY', 'customer-A',
            'trial', (string) $owner->id,
        );

        [$other, $otherOrganizationId, $otherProductId] = $this->issuer('Directory Other Company', 'VENDOR.OTHERDIRECTORY');
        app(KslpDeveloperKeys::class)->issue(
            $otherOrganizationId, 'VENDOR.OTHERDIRECTORY', 'private-other-customer',
            'trial', (string) $other->id,
        );

        $url = '/developer/apps/'.$productId.'/keys/directory';
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => 0])
            ->get($url)->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $response = $this->get($url)->assertOk()
            ->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.customer_reference', 'customer-A')
            ->assertJsonPath('page', 1)
            ->assertJsonPath('has_more', false);
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertDontSee($issued['key'])
            ->assertDontSee(hash('sha256', $issued['key']))
            ->assertDontSee('private-other-customer')
            ->assertJsonMissingPath('records.0.key_digest');

        $this->get('/developer/apps/'.$otherProductId.'/keys/directory')->assertNotFound();
        $this->get($url.'?customer=customer-A')->assertJsonCount(1, 'records');
        $this->get($url.'?customer=customer-%')->assertJsonCount(0, 'records');
        $this->get('/developer/apps/not-a-uuid/keys/directory')->assertNotFound();
    }

    public function test_directory_pages_are_bounded_deterministic_and_read_only(): void
    {
        [$owner, $organizationId, $productId] = $this->issuer('Directory Paging Company');
        for ($i = 1; $i <= 26; $i++) {
            app(KslpDeveloperKeys::class)->issue(
                $organizationId, 'VENDOR.DIRECTORY',
                sprintf('directory-customer-%03d', $i),
                'trial', (string) $owner->id,
            );
        }

        $url = '/developer/apps/'.$productId.'/keys/directory';
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $first = $this->get($url.'?page=1')->assertOk()
            ->assertJsonCount(25, 'records')
            ->assertJsonPath('page_size', 25)
            ->assertJsonPath('has_more', true);
        $second = $this->get($url.'?page=2')->assertOk()
            ->assertJsonCount(1, 'records')
            ->assertJsonPath('has_more', false);
        $ids = array_merge(
            array_column($first->json('records'), 'key_id'),
            array_column($second->json('records'), 'key_id'),
        );
        self::assertCount(26, array_unique($ids));
        self::assertSame(26, DB::table('kslp_license_keys')->count());

        $this->getJson($url.'?page=41')->assertUnprocessable();
        $this->getJson($url.'?page=0')->assertUnprocessable();
        $this->getJson($url.'?customer='.str_repeat('x', 129))->assertUnprocessable();
        self::assertSame(26, DB::table('kslp_license_keys')->count());
    }

    public function test_directory_rejects_corrupted_cross_tenant_and_product_links(): void
    {
        [$ownerA, $orgA, $productA] = $this->issuer(
            'Corrupt Directory A', 'VENDOR.DIRECTORYA',
        );
        $issuedA = app(KslpDeveloperKeys::class)->issue(
            $orgA, 'VENDOR.DIRECTORYA', 'private-owner-a',
            'trial', (string) $ownerA->id,
        );

        [$ownerB, $orgB, $productB] = $this->issuer(
            'Corrupt Directory B', 'VENDOR.DIRECTORYB',
        );
        app(KslpDeveloperKeys::class)->issue(
            $orgB, 'VENDOR.DIRECTORYB', 'customer-b',
            'trial', (string) $ownerB->id,
        );

        $keyId = DB::table('kslp_license_keys')
            ->where('license_id', $issuedA['license_id'])->value('id');
        self::assertNotNull($keyId);

        // A corrupted issuer association must not make another tenant's
        // historic customer reference appear in that tenant's directory.
        DB::table('kslp_license_keys')->where('id', $keyId)
            ->update(['organization_id' => $orgB]);
        $this->actingAs($ownerB)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/developer/apps/'.$productB.'/keys/directory')
            ->assertOk()->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.customer_reference', 'customer-b');

        // A product mismatch inside the original issuer also fails closed.
        DB::table('kslp_license_keys')->where('id', $keyId)
            ->update([
                'organization_id' => $orgA,
                'licensed_product_id' => $productB,
            ]);
        $this->actingAs($ownerA)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/developer/apps/'.$productA.'/keys/directory')
            ->assertOk()->assertJsonCount(0, 'records');

        // Restore the legitimate relationship, but corrupt the historical
        // display prefix; the browser may only receive "Unavailable".
        DB::table('kslp_license_keys')->where('id', $keyId)
            ->update([
                'licensed_product_id' => $productA,
                'display_prefix' => '=malicious-csv',
            ]);
        $this->getJson('/developer/apps/'.$productA.'/keys/directory')
            ->assertOk()->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.masked_key', 'Unavailable')
            ->assertJsonPath('records.0.customer_reference', 'private-owner-a')
            ->assertDontSee($issuedA['key']);
    }

}
