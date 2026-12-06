<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Models\User;
use App\Services\Mail\AttachmentVirusScanner;
use App\Services\Mail\NativeMailService;
use App\Services\Mail\PrivateDraftAttachmentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class NativeMailFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_directory_keeps_configured_owner_and_excludes_ineligible_staff(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $this->addStaffPasskey($customer);
        $customer->customerProfile()->create([
            'account_type' => 'individual',
            'phone' => '+91 9000000002',
            'country' => 'India',
        ]);
        DB::table('kmj_mail_staff')->insert([
            'user_id' => $customer->id,
            'granted_by_user_id' => $owner->id,
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $directory = collect(app(NativeMailService::class)->directory())->keyBy('id');
        self::assertSame('owner', $directory[$owner->id]['role']);
        self::assertSame('staff', $directory[$staff->id]['role']);
        self::assertFalse($directory->has($customer->id));
        self::assertArrayNotHasKey('email', $directory[$owner->id]);

        config()->set('kmj-super-admin.owner_email', 'different-owner@example.invalid');
        DB::table('kmj_mail_staff')->where('user_id', $staff->id)->update(['revoked_at' => now()]);
        $directory = collect(app(NativeMailService::class)->directory())->keyBy('id');
        self::assertFalse($directory->has($owner->id));
        self::assertFalse($directory->has($staff->id));
        self::assertFalse($directory->has($customer->id));
    }

    public function test_owner_flag_does_not_bypass_exact_configured_mail_admin_identity(): void
    {
        $owner = $this->owner();
        self::assertTrue(app(NativeMailService::class)->allowed($owner));
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail')->assertOk();

        config()->set('kmj-super-admin.owner_email', 'different-owner@example.invalid');
        self::assertFalse(app(NativeMailService::class)->allowed($owner));
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail')->assertForbidden();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => $owner->getKey()])
            ->assertForbidden();

        config()->set('kmj-super-admin.owner_email', (string) $owner->email);
        self::assertTrue(app(NativeMailService::class)->allowed($owner));
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail')->assertOk();
    }

    public function test_jmap_pilot_requires_exact_configured_mail_owner_not_just_owner_flag(): void
    {
        $owner = $this->owner();
        config()->set('kmj-mail-engine.pilot_enabled', true);
        config()->set('kmj-mail-engine.pilot_owner_id', (int) $owner->getKey());
        // The pilot lacks a configured transport token, so the old endpoint
        // would return 503 instead of refusing the unauthorized principal.
        config()->set('kmj-super-admin.owner_email', 'another-owner@example.invalid');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/operator/mail/jmap/inbox', ['position' => 0])
            ->assertForbidden();
    }

    public function test_authorized_staff_gets_mailbox_only_not_owner_mail_settings(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        config()->set('kmj-mail-engine.pilot_enabled', true);
        config()->set('kmj-mail-engine.pilot_owner_id', (int) $owner->getKey());

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertOk();
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail')->assertForbidden();
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail/smtp')->assertForbidden();
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/operator/mail/jmap/inbox', ['position' => 0])
            ->assertForbidden();
    }

    public function test_mail_engine_admin_is_separate_from_private_mailbox(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('mail-center')
                ->has('mailbox')
                ->has('staff', 0));

        $this->get('/operator/mail-engine')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-mail-engine')
                ->has('staff', 1)
                ->where('staff.0.user_id', $staff->id)
                ->where('platformSubmissionCounts.queued', 0)
                ->where('platformSubmissionCounts.mta_accepted', 0)
                ->has('nativeHealth.status')
                ->has('nativeHealth.age_seconds')
                ->has('nativeHealth.candidate_pid')
                ->missing('mailbox')
                ->missing('externalInbox')
                ->missing('selectedThread'));

        $this->get('/operator/mail-engine/smtp')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-mail-smtp')
                ->has('smtp')
                ->missing('mailbox'));

        $this->actingAs($staff)->get('/operator/mail-engine')->assertForbidden();
        $this->get('/operator/mail-engine/smtp')->assertForbidden();
        $this->post('/operator/mail-engine/staff', ['target_user_id' => $owner->id])->assertForbidden();
        $this->post('/operator/mail-engine/smtp/pause')->assertForbidden();
        $this->post('/operator/mail-engine/staff/'.$staff->id.'/sender-alias', ['sender_alias' => 'staff@kmjtechno.com'])->assertForbidden();
        $this->post('/operator/mail-engine/staff/'.$staff->id.'/revoke')->assertForbidden();
        $this->post('/operator/mail-engine/smtp/theme', ['theme' => 'default'])->assertForbidden();
        $this->post('/operator/mail-engine/smtp/test', [])->assertForbidden();
        $this->post('/operator/mail-engine/smtp/activate', [])->assertForbidden();
        $this->post('/operator/mail-engine/smtp/credentials', [])->assertForbidden();
        $this->get('/team/mail')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('mail-center')
                ->where('audience', 'staff')
                ->has('mailbox')
                ->has('staff', 0)
                ->where('jmapOwnerInboxEnabled', false)
                ->where('externalInbox', null)
                ->missing('legacyTransport')
                ->missing('platformSubmissionCounts')
                ->missing('nativeHealth'));
        $this->postJson('/operator/mail/ai/generate', [
            'mode' => 'compose',
            'instruction' => 'Write an email',
            'consent_to_ai_processing' => true,
        ])->assertForbidden();
        $this->postJson('/team/mail/ai/generate', [
            'mode' => 'compose',
            'instruction' => 'Write an email',
        ])->assertUnprocessable()->assertJsonValidationErrors('consent_to_ai_processing');
    }

    public function test_engine_staff_admin_actions_return_to_engine_not_mailbox(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail-engine/staff/'.$staff->id.'/revoke')
            ->assertRedirect('/operator/mail-engine');

        $this->assertDatabaseHas('kmj_mail_staff', ['user_id' => $staff->id]);
        $this->actingAs($staff)->get('/team/mail')->assertForbidden();

        $this->actingAs($owner)->post('/operator/mail-engine/staff', ['target_user_id' => $staff->id])
            ->assertRedirect('/operator/mail-engine');
        $this->actingAs($staff)->get('/team/mail')->assertOk();
    }

    public function test_mismatched_owner_cannot_use_direct_service_staff_grant(): void
    {
        $owner = $this->owner();
        $staff = User::factory()->create(['email_verified_at' => now()]);
        config()->set('kmj-super-admin.owner_email', 'other-owner@example.invalid');

        $this->expectException(HttpException::class);
        app(NativeMailService::class)->grantStaff($owner, $staff->getKey());
    }

    public function test_mismatched_owner_cannot_use_direct_service_staff_revocation(): void
    {
        $owner = $this->owner();
        $staff = User::factory()->create(['email_verified_at' => now()]);
        DB::table('kmj_mail_staff')->insert([
            'user_id' => $staff->getKey(),
            'granted_by_user_id' => $owner->getKey(),
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config()->set('kmj-super-admin.owner_email', 'other-owner@example.invalid');

        $this->expectException(HttpException::class);
        app(NativeMailService::class)->revokeStaff($owner, $staff->getKey());
    }

    public function test_owner_can_grant_and_revoke_verified_staff_without_customer_membership(): void
    {
        $owner = $this->owner();
        $staff = User::factory()->create(['email_verified_at' => now()]);
        $unverified = User::factory()->unverified()->create();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => $unverified->id])
            ->assertNotFound();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => $staff->id])
            ->assertRedirect('/operator/mail');
        $this->assertDatabaseHas('kmj_mail_staff', [
            'user_id' => $staff->id,
            'granted_by_user_id' => $owner->id,
            'revoked_at' => null,
        ]);

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertForbidden();
        $this->addStaffPasskey($staff);
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertOk();

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => $unverified->id])
            ->assertForbidden();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff/'.$staff->id.'/revoke')
            ->assertRedirect('/operator/mail');

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertForbidden();
    }

    public function test_external_customer_cannot_gain_native_mail_access_even_with_legacy_staff_grant(): void
    {
        $owner = $this->owner();
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $customer->customerProfile()->create([
            'account_type' => 'individual',
            'phone' => '+91 9000000000',
            'country' => 'India',
        ]);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => $customer->id])
            ->assertStatus(422);
        $this->assertDatabaseMissing('kmj_mail_staff', ['user_id' => $customer->id]);

        // Defense in depth: stale or accidentally inserted staff grants are
        // NOT sufficient to turn a customer into an internal mail principal.
        DB::table('kmj_mail_staff')->insert([
            'user_id' => $customer->id,
            'granted_by_user_id' => $owner->id,
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($customer)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertForbidden();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', [
                'recipient_id' => $customer->id,
                'subject' => 'Not staff',
                'body' => 'No internal mailbox may be created',
                'client_key' => (string) Str::uuid(),
            ])->assertStatus(422);
        $this->assertDatabaseCount('kmj_mail_messages', 0);
    }

    public function test_customer_profile_overrides_accidental_owner_flag_for_mail_console(): void
    {
        $owner = $this->owner();
        $owner->customerProfile()->create([
            'account_type' => 'individual',
            'phone' => '+91 9000000001',
            'country' => 'India',
        ]);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail')->assertForbidden();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => 42])->assertForbidden();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail/smtp')->assertForbidden();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/operator/mail/ai/generate', [])->assertForbidden();
    }

    public function test_internal_send_creates_private_sent_and_inbox_copies_once_without_smtp(): void
    {
        Mail::fake();
        Notification::fake();
        [$owner, $staff] = $this->ownerAndStaff();
        $token = (string) Str::uuid();
        $payload = [
            'recipient_id' => $staff->id,
            'subject' => 'Weekly service handoff',
            'body' => "Hello colleague,\nHere is the status.",
            'client_key' => $token,
        ];

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', $payload)
            ->assertRedirect('/operator/mail?folder=sent');
        // The same client idempotency token must not send another copy.
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', $payload)
            ->assertRedirect('/operator/mail?folder=sent');

        $this->assertDatabaseCount('kmj_mail_messages', 2);
        $this->assertDatabaseHas('kmj_mail_messages', [
            'mailbox_user_id' => $owner->id, 'sender_user_id' => $owner->id,
            'recipient_user_id' => $staff->id, 'folder' => 'sent',
        ]);
        $this->assertDatabaseHas('kmj_mail_messages', [
            'mailbox_user_id' => $staff->id, 'sender_user_id' => $owner->id,
            'recipient_user_id' => $staff->id, 'folder' => 'inbox', 'read_at' => null,
        ]);

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mailbox.unread', 1)
                ->has('mailbox.items', 1)
                ->where('mailbox.items.0.subject', 'Weekly service handoff'));

        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_empty_inbox_never_exposes_sent_message_previews(): void
    {
        Mail::fake();
        Notification::fake();
        [$owner, $staff] = $this->ownerAndStaff();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', [
                'recipient_id' => $staff->id,
                'subject' => 'Actual private progress update',
                'body' => 'Real correspondence visible only to the authorized sender.',
                'client_key' => (string) Str::uuid(),
            ])->assertRedirect('/operator/mail?folder=sent');

        $this->actingAs($owner)->get('/operator/mail')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('folder', 'inbox')
            ->where('mailbox.total', 0)
            ->has('mailbox.items', 0)
            ->where('recentSent', null));

        $this->actingAs($owner)->get('/operator/mail?q=missing')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mailbox.total', 0)
            ->where('recentSent', null));

        $this->actingAs($owner)->get('/operator/mail?folder=sent')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mailbox.total', 1)
            ->where('mailbox.items.0.subject', 'Actual private progress update')
            ->where('recentSent', null));

        $this->actingAs($staff)->get('/team/mail')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mailbox.total', 1)
            ->where('recentSent', null));
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_reading_thread_marks_only_own_mailbox_read_and_rejects_others(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $outsider = User::factory()->create();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', [
                'recipient_id' => $staff->id, 'subject' => 'Private',
                'body' => 'Workspace handoff', 'client_key' => (string) Str::uuid(),
            ]);
        $inbox = DB::table('kmj_mail_messages')->where('mailbox_user_id', $staff->id)->first();
        $sent = DB::table('kmj_mail_messages')->where('mailbox_user_id', $owner->id)->first();

        $this->actingAs($outsider)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail?message='.$inbox->id)->assertForbidden();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail?message='.$inbox->id)->assertNotFound();
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail?message='.$sent->id)->assertNotFound();

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail?message='.$inbox->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('selectedThread.items', 1)
                ->where('selectedThread.items.0.body', 'Workspace handoff')
                ->where('mailbox.unread', 0));

        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $sent->id, 'folder' => 'sent',
        ]);
    }

    public function test_team_can_reply_within_existing_thread_but_cannot_fake_other_conversation(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $other = User::factory()->create();
        $this->addStaffPasskey($other);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => $other->id]);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', [
                'recipient_id' => $staff->id, 'subject' => 'Work item',
                'body' => 'Please confirm.', 'client_key' => (string) Str::uuid(),
            ]);
        $inbox = DB::table('kmj_mail_messages')->where('mailbox_user_id', $staff->id)->first();
        $wrong = [
            'recipient_id' => $other->id, 'subject' => 'Re: Work item',
            'body' => 'Wrong recipient', 'client_key' => (string) Str::uuid(),
            'reply_to_id' => $inbox->id,
        ];

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/send', $wrong)->assertForbidden();

        $wrong['recipient_id'] = $owner->id;
        $wrong['client_key'] = (string) Str::uuid();
        $wrong['body'] = 'Confirmed, thank you.';
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/send', $wrong)->assertRedirect('/team/mail?folder=sent');

        $this->assertSame(4, DB::table('kmj_mail_messages')->count());
        $this->assertSame(1, DB::table('kmj_mail_messages')->distinct()->count('thread_id'));
    }

    public function test_draft_save_edit_and_repeat_send_has_one_recipient_copy(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts', ['subject' => '', 'body' => ''])
            ->assertRedirect('/operator/mail?folder=drafts');

        $draft = DB::table('kmj_mail_messages')->where('mailbox_user_id', $owner->id)->first();
        $this->assertSame('drafts', $draft->folder);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts', [
                'draft_id' => $draft->id,
                'recipient_id' => $staff->id,
                'subject' => 'Approved update',
                'body' => 'Status has changed.',
            ])->assertRedirect('/operator/mail?folder=drafts');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts/'.$draft->id.'/send')->assertRedirect('/operator/mail?folder=sent');
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts/'.$draft->id.'/send')->assertRedirect('/operator/mail?folder=sent');

        $this->assertDatabaseCount('kmj_mail_messages', 2);
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $draft->id, 'folder' => 'sent', 'subject' => 'Approved update',
        ]);
    }

    public function test_edited_draft_is_submitted_in_place_and_changed_retry_is_rejected(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts', [
                'recipient_id' => $staff->id, 'subject' => 'Old draft', 'body' => 'Old body',
            ])->assertRedirect('/operator/mail?folder=drafts');
        $draft = DB::table('kmj_mail_messages')->where('mailbox_user_id', $owner->id)->first();
        $payload = [
            'recipient_type' => 'internal', 'recipient_id' => $staff->id,
            'subject' => 'Final subject', 'body' => 'Final edited message',
        ];

        $this->post('/operator/mail/drafts/'.$draft->id.'/send', $payload)
            ->assertRedirect('/operator/mail?folder=sent');
        $this->post('/operator/mail/drafts/'.$draft->id.'/send', $payload)
            ->assertRedirect('/operator/mail?folder=sent');
        $this->post('/operator/mail/drafts/'.$draft->id.'/send', array_replace($payload, ['body' => 'Changed retry']))
            ->assertConflict();

        $this->assertDatabaseCount('kmj_mail_messages', 2);
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $draft->id, 'folder' => 'sent', 'subject' => 'Final subject', 'body' => 'Final edited message',
        ]);
        $this->assertDatabaseHas('kmj_mail_messages', [
            'mailbox_user_id' => $staff->id, 'folder' => 'inbox', 'body' => 'Final edited message',
        ]);
        $this->assertDatabaseMissing('kmj_mail_messages', ['folder' => 'drafts']);
    }

    public function test_private_draft_autosave_is_idempotent_and_rejects_stale_edits_and_sends(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $url = '/operator/mail/drafts/autosave';
        $key = (string) Str::uuid();
        $payload = [
            'client_key' => $key, 'recipient_type' => 'internal', 'recipient_id' => $staff->id,
            'subject' => 'Private draft', 'body' => 'Version one',
        ];

        $first = $this->postJson($url, $payload)->assertOk()
            ->assertJsonStructure(['draft_id', 'draft_revision']);
        $id = (int) $first->json('draft_id');
        $revision = (string) $first->json('draft_revision');
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $revision);
        self::assertStringContainsString('no-store', (string) $first->headers->get('Cache-Control'));
        $this->postJson($url, $payload)->assertOk()->assertExactJson($first->json());
        $this->postJson($url, array_replace($payload, ['body' => 'Changed create retry']))
            ->assertConflict();
        $this->assertDatabaseCount('kmj_mail_messages', 1);

        $update = array_replace($payload, [
            'draft_id' => $id, 'draft_revision' => $revision, 'body' => 'Version two',
        ]);
        $second = $this->postJson($url, $update)->assertOk();
        $newRevision = (string) $second->json('draft_revision');
        self::assertNotSame($revision, $newRevision);
        $this->postJson($url, $update)->assertOk()->assertExactJson($second->json());
        $this->postJson($url, array_replace($update, ['body' => 'Stale overwrite']))
            ->assertConflict();
        $this->post('/operator/mail/drafts/'.$id.'/send', array_replace($update, ['body' => 'Stale send']))
            ->assertConflict();
        $this->post('/operator/mail/send', [
            'recipient_id' => $staff->id, 'client_key' => $key,
            'subject' => 'Private draft', 'body' => 'Version two',
        ])->assertSessionHasErrors('client_key');
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $id, 'folder' => 'drafts', 'body' => 'Version two',
        ]);
        $this->assertDatabaseCount('kmj_mail_messages', 1);

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/team/mail/drafts/autosave', $update)->assertNotFound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts/'.$id.'/send', array_replace($update, [
                'draft_revision' => $newRevision, 'body' => 'Final version',
            ]))->assertRedirect('/operator/mail?folder=sent');
        $this->assertDatabaseCount('kmj_mail_messages', 2);
        $this->assertDatabaseHas('kmj_mail_messages', ['id' => $id, 'folder' => 'sent']);
        $this->postJson($url, $update)->assertConflict();
    }

    public function test_reply_autosave_preserves_private_conversation_and_rejects_foreign_anchors(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', [
                'recipient_id' => $staff->id, 'subject' => 'Original', 'body' => 'Original message',
                'client_key' => (string) Str::uuid(),
            ])->assertRedirect('/operator/mail?folder=sent');
        $inbox = DB::table('kmj_mail_messages')->where('mailbox_user_id', $staff->id)->first();
        $foreign = DB::table('kmj_mail_messages')->where('mailbox_user_id', $owner->id)->first();
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()]);
        $url = '/team/mail/drafts/autosave';
        $payload = [
            'client_key' => (string) Str::uuid(), 'recipient_type' => 'internal',
            'recipient_id' => $owner->id, 'reply_to_id' => $inbox->id,
            'subject' => 'Re: Original', 'body' => 'Private reply',
        ];

        $this->postJson($url, array_replace($payload, ['reply_to_id' => $foreign->id]))
            ->assertNotFound();
        $this->postJson($url, array_replace($payload, ['recipient_id' => $staff->id]))
            ->assertForbidden();
        $saved = $this->postJson($url, $payload)->assertOk();
        $id = (int) $saved->json('draft_id');
        $this->postJson($url, $payload)->assertOk()->assertExactJson($saved->json());
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $id, 'folder' => 'drafts', 'thread_id' => $inbox->thread_id,
        ]);
        $this->assertDatabaseCount('kmj_mail_messages', 3);
        $this->post('/team/mail/drafts/'.$id.'/send', array_replace($payload, [
            'draft_revision' => $saved->json('draft_revision'), 'body' => 'Final reply',
        ]))->assertRedirect('/team/mail?folder=sent');
        $this->assertDatabaseCount('kmj_mail_messages', 4);
        self::assertSame(1, DB::table('kmj_mail_messages')->distinct()->count('thread_id'));
        $this->assertDatabaseHas('kmj_mail_messages', [
            'mailbox_user_id' => $owner->id, 'folder' => 'inbox', 'body' => 'Final reply',
        ]);
    }

    public function test_reopened_reply_draft_with_changed_correspondent_starts_new_thread(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', [
                'recipient_id' => $staff->id, 'subject' => 'Original', 'body' => 'Original message',
                'client_key' => (string) Str::uuid(),
            ])->assertRedirect('/operator/mail?folder=sent');
        $inbox = DB::table('kmj_mail_messages')->where('mailbox_user_id', $staff->id)->first();
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()]);
        $payload = [
            'client_key' => (string) Str::uuid(), 'recipient_type' => 'internal',
            'recipient_id' => $owner->id, 'reply_to_id' => $inbox->id,
            'subject' => 'Re: Original', 'body' => 'Draft body',
        ];
        $saved = $this->postJson('/team/mail/drafts/autosave', $payload)->assertOk();
        $id = (int) $saved->json('draft_id');
        $changed = array_replace($payload, [
            'draft_id' => $id, 'draft_revision' => $saved->json('draft_revision'),
            'recipient_id' => $staff->id, 'reply_to_id' => null,
        ]);
        $this->postJson('/team/mail/drafts/autosave', $changed)->assertOk();
        $draft = DB::table('kmj_mail_messages')->where('id', $id)->first();
        self::assertNotSame($inbox->thread_id, $draft->thread_id);
        $this->assertDatabaseCount('kmj_mail_messages', 3);
    }

    public function test_attachment_intake_cannot_cross_mailbox_or_silently_send_internal_draft(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        config(['kmj-mail-attachments.intake_enabled' => true]);
        $this->app->instance(AttachmentVirusScanner::class, new class implements AttachmentVirusScanner
        {
            public function scan(string $bytes): string
            {
                return 'clean';
            }
        });
        $draftId = app(NativeMailService::class)->saveDraft($owner, null, $staff->id, 'Draft', 'Private body');
        $store = app(PrivateDraftAttachmentStore::class);
        $receipt = $store->add($owner, $draftId, (string) Str::uuid(), 'Report.txt', "Synthetic private text.\n");
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()]);
        $url = '/team/mail/drafts/'.$draftId.'/attachments';
        $this->getJson($url)->assertNotFound();
        $this->get($url.'/'.$receipt['id'].'/download')->assertNotFound();
        $this->deleteJson($url.'/'.$receipt['id'])->assertNotFound();
        $this->post($url, [
            'client_key' => (string) Str::uuid(),
            'file' => UploadedFile::fake()->createWithContent('Foreign.txt', "Synthetic private text.\n"),
        ], ['Accept' => 'application/json'])->assertNotFound();
        $this->assertDatabaseCount('kmj_mail_draft_attachments', 1);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts/'.$draftId.'/send')->assertConflict();
        $this->assertDatabaseCount('kmj_mail_messages', 1);
        $this->assertDatabaseHas('kmj_mail_messages', ['id' => $draftId, 'folder' => 'drafts']);

        $store->remove($owner, $draftId, $receipt['id']);
        $this->post('/operator/mail/drafts/'.$draftId.'/send')->assertRedirect('/operator/mail?folder=sent');
        $this->assertDatabaseCount('kmj_mail_messages', 2);
    }

    public function test_trash_and_restore_only_mutate_the_current_mailbox_copy(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', [
                'recipient_id' => $staff->id, 'subject' => 'Message',
                'body' => 'Body', 'client_key' => (string) Str::uuid(),
            ]);
        $sent = DB::table('kmj_mail_messages')->where('mailbox_user_id', $owner->id)->first();
        $inbox = DB::table('kmj_mail_messages')->where('mailbox_user_id', $staff->id)->first();

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/messages/'.$sent->id.'/trash')->assertNotFound();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/messages/'.$sent->id.'/trash')->assertRedirect('/operator/mail?folder=trash');
        $this->assertDatabaseHas('kmj_mail_messages', ['id' => $inbox->id, 'folder' => 'inbox']);
        $this->assertDatabaseHas('kmj_mail_messages', ['id' => $sent->id, 'folder' => 'trash']);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/messages/'.$sent->id.'/restore')->assertRedirect('/operator/mail');
        $this->assertDatabaseHas('kmj_mail_messages', ['id' => $sent->id, 'folder' => 'sent']);
    }

    public function test_nonstaff_customer_cannot_send_and_user_selected_external_recipient_is_rejected(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $outsider = User::factory()->create();

        $this->actingAs($outsider)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/send', [
                'recipient_id' => $owner->id, 'subject' => 'No',
                'body' => 'Do not permit.', 'client_key' => (string) Str::uuid(),
            ])->assertForbidden();

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/send', [
                'recipient_id' => $outsider->id,
                'to' => 'outsider@example.com',
                'subject' => 'No',
                'body' => 'Cannot deliver to outsider.',
                'client_key' => (string) Str::uuid(),
            ])->assertStatus(422);
        $this->assertDatabaseCount('kmj_mail_messages', 0);
    }

    public function test_private_star_archive_read_and_restore_are_not_visible_to_other_mailboxes(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', [
                'recipient_id' => $staff->id,
                'subject' => 'Review request',
                'body' => 'Please review the document.',
                'client_key' => (string) Str::uuid(),
            ]);

        $inbox = DB::table('kmj_mail_messages')->where('mailbox_user_id', $staff->id)->first();
        $sent = DB::table('kmj_mail_messages')->where('mailbox_user_id', $owner->id)->first();
        $url = '/team/mail/messages/manage';
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post($url, ['ids' => [$sent->id], 'action' => 'star', 'folder' => 'inbox'])
            ->assertNotFound();

        foreach (['star', 'archive', 'unread'] as $action) {
            $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
                ->post($url, ['ids' => [$inbox->id], 'action' => $action, 'folder' => 'inbox'])
                ->assertRedirect('/team/mail?folder=inbox');
        }

        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $inbox->id, 'mailbox_user_id' => $staff->id,
            'folder' => 'archive', 'is_starred' => true, 'read_at' => null,
        ]);
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $sent->id, 'mailbox_user_id' => $owner->id,
            'folder' => 'sent', 'is_starred' => false,
        ]);

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail?folder=archive&message='.$inbox->id)->assertOk();
        $this->assertNotNull(DB::table('kmj_mail_messages')->where('id', $inbox->id)->value('read_at'));

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail?folder=starred')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('mailbox.items', 1)
                ->where('mailbox.items.0.starred', true));
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post($url, ['ids' => [$inbox->id], 'action' => 'trash', 'folder' => 'archive'])
            ->assertRedirect('/team/mail?folder=archive');
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post($url, ['ids' => [$inbox->id], 'action' => 'restore', 'folder' => 'trash'])
            ->assertRedirect('/team/mail?folder=trash');
        $this->assertDatabaseHas('kmj_mail_messages', ['id' => $inbox->id, 'folder' => 'archive']);
    }

    public function test_bulk_mail_management_is_atomic_with_owner_scope_and_rejects_invalid_actions(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        for ($i = 1; $i <= 2; $i++) {
            $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
                ->post('/operator/mail/send', [
                    'recipient_id' => $staff->id, 'subject' => 'Update '.$i,
                    'body' => 'Note '.$i, 'client_key' => (string) Str::uuid(),
                ]);
        }
        $ids = DB::table('kmj_mail_messages')->where('mailbox_user_id', $staff->id)
            ->orderBy('id')->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $foreignId = (int) DB::table('kmj_mail_messages')
            ->where('mailbox_user_id', $owner->id)->value('id');

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/messages/manage', [
                'ids' => [$ids[0], $foreignId], 'action' => 'trash',
            ])->assertNotFound();
        $this->assertSame(2, DB::table('kmj_mail_messages')
            ->where('mailbox_user_id', $staff->id)->where('folder', 'inbox')->count());

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/messages/manage', [
                'ids' => $ids, 'action' => 'star', 'folder' => 'inbox',
            ])->assertRedirect('/team/mail?folder=inbox');
        $this->assertSame(2, DB::table('kmj_mail_messages')
            ->where('mailbox_user_id', $staff->id)->where('is_starred', true)->count());

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/messages/manage', [
                'ids' => [$ids[0], $ids[0]], 'action' => 'trash',
            ])->assertSessionHasErrors('ids.1');
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/messages/manage', [
                'ids' => $ids, 'action' => 'send',
            ])->assertSessionHasErrors('action');
    }

    public function test_mailbox_pagination_never_fetches_more_than_forty_private_messages(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $now = now();
        for ($i = 1; $i <= 45; $i++) {
            DB::table('kmj_mail_messages')->insert([
                'mailbox_user_id' => $staff->id,
                'sender_user_id' => $owner->id,
                'recipient_user_id' => $staff->id,
                'thread_id' => (string) Str::uuid(),
                'folder' => 'inbox',
                'subject' => 'Private note '.$i,
                'body' => 'Internal only',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail?folder=inbox')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('mailbox.items', 40)
                ->where('mailbox.total', 45)
                ->where('mailbox.page', 1)
                ->where('mailbox.has_more', true));
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail?folder=inbox&page=2')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('mailbox.items', 5)
                ->where('mailbox.total', 45)
                ->where('mailbox.page', 2)
                ->where('mailbox.has_more', false));
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail?folder=inbox&page=1001')->assertSessionHasErrors('page');
    }

    public function test_approved_dashboard_metrics_are_real_and_scoped_to_each_private_mailbox(): void
    {
        Mail::fake();
        [$owner, $staff] = $this->ownerAndStaff();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send', [
                'recipient_id' => $staff->id,
                'subject' => 'CodeBridge delivery update',
                'body' => 'Only the owner and staff copies can be read.',
                'client_key' => (string) Str::uuid(),
            ])->assertRedirect('/operator/mail?folder=sent');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail?folder=sent')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mailMetrics.total_messages', 1)
                ->where('mailMetrics.unread', 0)
                ->where('mailMetrics.mail_text_bytes', strlen('CodeBridge delivery update') + strlen('Only the owner and staff copies can be read.')));

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mailMetrics.total_messages', 1)
                ->where('mailMetrics.unread', 1));

        $staffMessage = (int) DB::table('kmj_mail_messages')
            ->where('mailbox_user_id', $staff->id)->value('id');

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/messages/manage', [
                'ids' => [$staffMessage],
                'action' => 'trash',
                'folder' => 'inbox',
            ])->assertRedirect();

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mailMetrics.total_messages', 0)
                ->where('mailMetrics.unread', 0)
                ->where('mailMetrics.mail_text_bytes', 0));

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail?folder=sent')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mailMetrics.total_messages', 1));
        Mail::assertNothingOutgoing();
    }

    public function test_revoking_a_staff_passkey_immediately_denies_mail_access_even_with_grant(): void
    {
        [$owner, $staff] = $this->ownerAndStaff();
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertOk();
        DB::table('passkeys')->where('user_id', $staff->getKey())->delete();
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/team/mail')->assertForbidden();
        $this->assertDatabaseHas('kmj_mail_staff', [
            'user_id' => $staff->getKey(), 'revoked_at' => null,
        ]);
    }

    /** @return array{User, User} */
    private function ownerAndStaff(): array
    {
        $owner = $this->owner();
        $staff = User::factory()->create(['email_verified_at' => now()]);
        $this->addStaffPasskey($staff);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => $staff->id])
            ->assertRedirect('/operator/mail');

        return [$owner, $staff];
    }

    private function addStaffPasskey(User $staff): void
    {
        DB::table('passkeys')->insert([
            'user_id' => $staff->getKey(),
            'name' => 'Internal staff mail test passkey',
            'credential_id' => 'mail-staff-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function owner(): User
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        config()->set('kmj-super-admin.owner_email', (string) $owner->email);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Native Mail test owner passkey',
            'credential_id' => 'mail-native-owner-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $owner;
    }
}
