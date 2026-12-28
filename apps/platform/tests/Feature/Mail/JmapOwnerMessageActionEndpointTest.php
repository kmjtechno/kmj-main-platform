<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Models\User;
use App\Services\Mail\JmapOwnerActionTransport;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

final class JmapOwnerMessageActionEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_and_non_owner_are_denied(): void
    {
        $this->postJson(route('kmj-mail.jmap-action'), [
            'action' => 'mark_read',
            'folder' => 'inbox',
            'ids' => ['m1'],
        ])->assertStatus(401);

        $owner = User::factory()->create(['is_platform_owner' => true]);
        $other = User::factory()->create(['is_platform_owner' => false]);
        config([
            'kmj-mail-engine.pilot_enabled' => true,
            'kmj-mail-engine.pilot_owner_id' => $owner->getKey(),
            'kmj-mail-engine.pilot_username' => 'owner@kmjtechno.com',
            'kmj-mail-engine.pilot_access_token' => 'test-token-value',
        ]);

        $this->actingAs($other)
            ->withSession(['auth.password_confirmed_at' => Date::now()->getTimestamp()])
            ->postJson(route('kmj-mail.jmap-action'), [
                'action' => 'mark_read',
                'folder' => 'inbox',
                'ids' => ['m1'],
            ])->assertForbidden();
    }

    public function test_delete_forever_is_rejected_outside_trash(): void
    {
        $owner = User::factory()->create(['is_platform_owner' => true]);
        config([
            'kmj-mail-engine.pilot_enabled' => true,
            'kmj-mail-engine.pilot_owner_id' => $owner->getKey(),
            'kmj-mail-engine.pilot_username' => 'owner@kmjtechno.com',
            'kmj-mail-engine.pilot_access_token' => 'test-token-value',
        ]);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => Date::now()->getTimestamp()])
            ->postJson(route('kmj-mail.jmap-action'), [
                'action' => 'delete_forever',
                'folder' => 'inbox',
                'ids' => ['m1'],
            ])->assertStatus(422)
            ->assertJson(['status' => 'trash_required']);
    }

    public function test_mark_read_updates_seen_keyword_via_jmap_email_set(): void
    {
        $owner = User::factory()->create(['is_platform_owner' => true]);
        config([
            'kmj-mail-engine.pilot_enabled' => true,
            'kmj-mail-engine.pilot_owner_id' => $owner->getKey(),
            'kmj-mail-engine.pilot_username' => 'owner@kmjtechno.com',
            'kmj-mail-engine.pilot_access_token' => 'test-token-value',
        ]);

        $history = [];
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'username' => 'owner@kmjtechno.com',
                'apiUrl' => 'https://mail.kmjtechno.com/jmap/',
                'primaryAccounts' => ['urn:ietf:params:jmap:mail' => 'acc1'],
                'accounts' => ['acc1' => ['name' => 'owner@kmjtechno.com', 'isPersonal' => true, 'isReadOnly' => false, 'accountCapabilities' => ['urn:ietf:params:jmap:mail' => new \stdClass]]],
            ], JSON_THROW_ON_ERROR)),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'methodResponses' => [
                    ['Email/set', [
                        'accountId' => 'acc1',
                        'updated' => ['m1' => null],
                    ], 'owner-action'],
                ],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $this->app->instance(JmapOwnerActionTransport::class, new JmapOwnerActionTransport(new Client(['handler' => $stack])));

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => Date::now()->getTimestamp()])
            ->postJson(route('kmj-mail.jmap-action'), [
                'action' => 'mark_read',
                'folder' => 'inbox',
                'ids' => ['m1'],
            ])->assertOk()
            ->assertJson([
                'status' => 'ok',
                'result' => [
                    'action' => 'mark_read',
                    'updated' => ['m1'],
                    'destroyed' => [],
                    'failed' => [],
                ],
            ]);

        $this->assertCount(2, $history);
        $payload = json_decode((string) $history[1]['request']->getBody(), true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame('Email/set', $payload['methodCalls'][0][0]);
        $this->assertSame(['keywords/$seen' => true], $payload['methodCalls'][0][1]['update']['m1']);
    }

    public function test_trash_moves_message_to_server_resolved_trash_mailbox(): void
    {
        $owner = User::factory()->create(['is_platform_owner' => true]);
        config([
            'kmj-mail-engine.pilot_enabled' => true,
            'kmj-mail-engine.pilot_owner_id' => $owner->getKey(),
            'kmj-mail-engine.pilot_username' => 'owner@kmjtechno.com',
            'kmj-mail-engine.pilot_access_token' => 'test-token-value',
        ]);

        $history = [];
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'username' => 'owner@kmjtechno.com',
                'apiUrl' => 'https://mail.kmjtechno.com/jmap/',
                'primaryAccounts' => ['urn:ietf:params:jmap:mail' => 'acc1'],
                'accounts' => ['acc1' => ['name' => 'owner@kmjtechno.com', 'isPersonal' => true, 'isReadOnly' => false, 'accountCapabilities' => ['urn:ietf:params:jmap:mail' => new \stdClass]]],
            ], JSON_THROW_ON_ERROR)),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'methodResponses' => [
                    ['Mailbox/get', [
                        'accountId' => 'acc1',
                        'state' => 's1',
                        'list' => [
                            ['id' => 'mb-inbox', 'name' => 'Inbox', 'parentId' => null, 'role' => 'inbox', 'sortOrder' => 1, 'totalEmails' => 1, 'unreadEmails' => 0],
                            ['id' => 'mb-trash', 'name' => 'Trash', 'parentId' => null, 'role' => 'trash', 'sortOrder' => 2, 'totalEmails' => 0, 'unreadEmails' => 0],
                        ],
                        'notFound' => [],
                    ], 'm1'],
                ],
            ], JSON_THROW_ON_ERROR)),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'methodResponses' => [
                    ['Email/set', [
                        'accountId' => 'acc1',
                        'updated' => ['m1' => null],
                    ], 'owner-action'],
                ],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $this->app->instance(JmapOwnerActionTransport::class, new JmapOwnerActionTransport(new Client(['handler' => $stack])));

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => Date::now()->getTimestamp()])
            ->postJson(route('kmj-mail.jmap-action'), [
                'action' => 'trash',
                'folder' => 'inbox',
                'ids' => ['m1'],
            ])->assertOk()
            ->assertJson([
                'status' => 'ok',
                'result' => [
                    'action' => 'trash',
                    'updated' => ['m1'],
                    'destroyed' => [],
                    'failed' => [],
                ],
            ]);

        $payload = json_decode((string) $history[2]['request']->getBody(), true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame(['mailboxIds' => ['mb-trash' => true]], $payload['methodCalls'][0][1]['update']['m1']);
    }
}
