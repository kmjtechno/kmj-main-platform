<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commerce\KmjProductCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SalesEnquiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(KmjProductCatalog::class)->syncAll();
        Mail::fake();
    }

    private function brief(): array
    {
        $response = $this->get('/contact-sales?product=kmj-calibration-pro&source=product');
        $response->assertOk()->assertSee('KMJ Calibration Pro')->assertSee('Project details');

        return [
            'reference' => $response->viewData('id'),
            'name' => 'Project buyer',
            'product' => 'kmj-calibration-pro',
            'intent' => 'quote',
            'country' => 'India',
            'timeline' => 'month',
            'source' => 'product',
            'details' => 'Two projectors for a curved display <script>bad()</script>',
            'email' => 'buyer@example.com',
            'consent' => '1',
        ];
    }

    public function test_omnidesk_plan_links_prefill_only_allowlisted_enquiry_details(): void
    {
        foreach (['Solo', 'Professional', 'Team', 'Business', 'Enterprise'] as $plan) {
            $this->get('/contact-sales?product=kmj-omnidesk&source=product&intent=quote&plan='.$plan)
                ->assertOk()
                ->assertViewHas('input', fn ($input) => $input['intent'] === 'quote'
                    && str_contains($input['details'], $plan)
                    && str_contains($input['details'], 'planned'));
        }

        $this->get('/contact-sales?product=kmj-omnidesk&source=product&plan=%3Cscript%3E')
            ->assertOk()->assertViewHas('input', fn ($input) => ! isset($input['details']));
        $this->get('/contact-sales?product=kmj-omnidesk&source=product&plan%5B%5D=Team')
            ->assertOk()->assertViewHas('input', fn ($input) => ! isset($input['details']));
        $this->get('/contact-sales?product=kmj-calibration-pro&source=product&plan=Team')
            ->assertOk()->assertViewHas('input', fn ($input) => ! isset($input['details']));
        $this->assertDatabaseCount('sales_enquiries', 0);
        Mail::assertNothingSent();
    }

    public function test_public_enquiry_is_private_idempotent_and_never_issues_an_order(): void
    {
        $brief = $this->brief();
        $before = DB::table('commerce_orders')->count();
        $this->post('/contact-sales', $brief)->assertRedirect('/contact-sales')->assertSessionHas('sales_receipt', $brief['reference']);
        $this->get('/contact-sales')->assertSee('Your brief is saved')->assertDontSee($brief['email']);
        $this->post('/contact-sales', $brief)->assertRedirect('/contact-sales');
        $this->post('/contact-sales', ['intent' => 'partner'] + $brief)->assertStatus(409);
        $this->assertDatabaseCount('sales_enquiries', 1);
        $this->assertDatabaseCount('commerce_orders', $before);
        $this->assertStringNotContainsString($brief['email'], DB::table('sales_enquiries')->value('brief'));
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_validation_resists_hidden_products_spam_and_cross_session_submissions(): void
    {
        $brief = $this->brief();
        $this->post('/contact-sales', ['product' => 'private-model'] + $brief)->assertStatus(422);
        $this->post('/contact-sales', ['consent' => '0'] + $brief)->assertStatus(422);
        $this->post('/contact-sales', ['fax' => 'robot'] + $brief)->assertStatus(422);
        $this->post('/contact-sales', ['reference' => (string) Str::uuid()] + $brief)->assertStatus(419);
        $this->post('/contact-sales', ['intent' => 'purchase'] + $brief)->assertStatus(422);
        $this->post('/contact-sales', ['email' => 'bad'] + $brief)->assertStatus(422);
        $this->post('/contact-sales', $brief)->assertTooManyRequests();
        $this->assertDatabaseCount('sales_enquiries', 0);
    }

    public function test_owner_desk_checks_identity_and_blocks_stale_or_incomplete_updates(): void
    {
        $brief = $this->brief();
        $this->post('/contact-sales', ['intent' => 'partner'] + $brief)->assertRedirect();
        $url = '/operator/sales/'.$brief['reference'];
        $this->get('/operator/sales')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/sales')->assertForbidden();
        $this->put($url, ['revision' => 1, 'stage' => 'closed'])->assertForbidden();

        $this->owning()->get('/operator/sales?intent=partner')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn ($page) => $page
                ->component('operator-sales')
                ->where('rows.0.email', 'buyer@example.com')
                ->where('rows.0.details', $brief['details'])
                ->missing('rows.0.brief')
                ->missing('rows.0.draft'))
            ->assertSee('buyer@example.com')->assertSee('Site pilot')
            ->assertSee('Planning only')->assertDontSee('<script>bad()', false);
        $this->get('/operator/sales?intent=demo')->assertDontSee('buyer@example.com');
        $this->put($url, ['revision' => 1, 'stage' => 'proposal'])->assertSessionHasErrors(['scope', 'estimate']);
        $draft = ['revision' => 1, 'stage' => 'proposal', 'estimate' => 17500, 'scope' => 'Private onsite review', 'follow_up' => '2026-01-01'];
        $this->put($url, $draft)->assertRedirect('/operator/sales');
        $this->put($url, $draft)->assertStatus(409);
        $this->put($url, $draft, ['X-Inertia' => 'true'])
            ->assertRedirect('/operator/sales')
            ->assertSessionHas('sales_conflict', $brief['reference']);
        $this->assertStringNotContainsString($draft['scope'], DB::table('sales_enquiries')->value('draft'));
        $this->get('/operator/sales')->assertOk()->assertSee('Follow-up due')->assertSee($draft['scope']);
        $this->get('/contact-sales')->assertDontSee('buyer@example.com')->assertDontSee($draft['scope']);
        Mail::assertNothingSent();
    }

    public function test_service_review_is_private_and_keeps_currency_out_of_live_billing(): void
    {
        $brief = ['product' => 'general', 'intent' => 'search_review', 'source' => 'checker'] + $this->brief();
        $this->post('/contact-sales', $brief)->assertRedirect();
        $this->post('/contact-sales', $brief)->assertRedirect();
        $this->assertDatabaseCount('sales_enquiries', 1);
        $this->post('/contact-sales', ['intent' => 'lead_workflow'] + $brief)->assertStatus(409);
        $this->owning()->get('/operator/sales?intent=search_review')
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.currency', 'INR')
                ->where('rows.0.source', 'checker')
                ->where('rows.0.suggestion', fn ($text) => str_contains($text, 'public pages')));
        $url = '/operator/sales/'.$brief['reference'];
        $draft = ['revision' => 1, 'stage' => 'proposal', 'estimate' => 99, 'scope' => 'Review five public URLs'];
        $this->put($url, ['currency' => 'XYZ'] + $draft)->assertSessionHasErrors('currency');
        $this->put($url, ['currency' => 'USD'] + $draft)->assertRedirect('/operator/sales');
        $this->get('/operator/sales')->assertInertia(fn ($page) => $page
            ->where('rows.0.currency', 'USD')
            ->where('rows.0.estimate', 99));
        $this->get('/digital-services')->assertDontSee($brief['email'])->assertDontSee($draft['scope']);
        Mail::assertNothingSent();
    }

    private function owning(): self
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $user->id,
            'name' => 'Sales desk passkey',
            'credential_id' => 'sales-control-'.$user->id,
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }
}
