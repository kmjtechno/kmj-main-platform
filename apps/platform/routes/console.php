<?php

use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\CooldownProbeService;
use App\Services\AiProviders\ModelFabricGateway;
use App\Services\AiProviders\ProviderManager;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('staging:bootstrap-admin {email} {--name=KMJ Staging Admin}', function () {
    if (! app()->environment('staging')) {
        $this->error('This command is restricted to APP_ENV=staging.');

        return Command::FAILURE;
    }

    $emailArgument = $this->argument('email');
    $nameOption = $this->option('name');

    if (! is_string($emailArgument) || ! is_string($nameOption)) {
        $this->error('Invalid staging admin arguments.');

        return Command::INVALID;
    }

    $email = $emailArgument;
    $name = $nameOption;
    $password = config('kmj.staging_admin_password', '');

    if (! is_string($password)) {
        $this->error('KMJ_STAGING_ADMIN_PASSWORD must be configured as a string.');

        return Command::FAILURE;
    }

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $this->error('A valid staging admin email is required.');

        return Command::INVALID;
    }

    if (mb_strlen($password) < 16) {
        $this->error('KMJ_STAGING_ADMIN_PASSWORD must be set to at least 16 characters.');

        return Command::FAILURE;
    }

    $user = User::query()->updateOrCreate(
        ['email' => $email],
        [
            'name' => $name,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
        ],
    );

    $this->info("Staging admin ready: {$user->email}");

    return Command::SUCCESS;
})->purpose('Create or reset the staging-only control-center operator account');

Artisan::command('staging:promote-platform-owner {email}', function () {
    if (! app()->environment('staging')) {
        $this->error('This command is restricted to APP_ENV=staging.');

        return Command::FAILURE;
    }

    $email = $this->argument('email');
    if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $this->error('A valid staging user email is required.');

        return Command::INVALID;
    }

    $user = User::query()->where('email', $email)->first();
    if (! $user instanceof User) {
        $this->error('Staging user not found.');

        return Command::FAILURE;
    }
    if (! $user->passkeys()->exists()) {
        $this->error('Enroll a passkey before granting platform-owner authority.');

        return Command::FAILURE;
    }

    $user->forceFill(['is_platform_owner' => true, 'platform_owner_granted_at' => now()])->save();
    $this->info('Platform-owner authority granted to the verified staging user.');

    return Command::SUCCESS;
})->purpose('Promote an existing passkey-enabled staging user to platform owner');

Schedule::command('outbox:work --limit=25 --max-attempts=8 --base-delay=15')
    ->everyMinute()
    ->withoutOverlapping(2);

// Automatically reconcile verified SANDBOX Razorpay inbox events against
// independently retrieved, captured and unrefunded provider evidence.
// In production, the command skips; no entitlement, license or charge occurs.
Schedule::command('payments:reconcile-razorpay-sandbox --limit=25')
    ->everyFiveMinutes()
    ->withoutOverlapping(5);

/*
| Read-only operator diagnostic for Home Office device enrollment.
| Does NOT revoke, enroll, configure, deploy or output any credentials/URLs.
| Laravel config() intentionally reads the effective cached production values.
*/
Artisan::command('codebridge:agent-origin-doctor', function () {
    $publicOrigin = rtrim((string) config('services.codebridge_gateway.agent_public_url', ''), '/');
    $privateUpstream = rtrim((string) config('services.codebridge_gateway.url', ''), '/');
    $enrollmentEnabled = config('codebridge.enabled', false) === true;

    // Home Office agent is currently pinned to the public KMJ origin.
    // A private loopback or unrelated HTTPS server must never be issued to it.
    $publicReady = $publicOrigin === 'https://kmjtechno.com';
    $upstreamReady = preg_match('/\\A(?:https:\\/\\/[^\\/?#]+|http:\\/\\/127[.]0[.]0[.]1:[1-9][0-9]{1,4})\\z/D', $privateUpstream) === 1;

    $this->line('CODEBRIDGE_PUBLIC_AGENT_ORIGIN='.($publicReady ? 'PASS' : 'FAIL'));
    $this->line('CODEBRIDGE_PRIVATE_MCP_UPSTREAM='.($upstreamReady ? 'CONFIGURED' : 'INVALID'));
    $this->line('CODEBRIDGE_ENROLLMENT_API='.($enrollmentEnabled ? 'CONFIG_ENABLED' : 'CONFIG_DISABLED'));

    $challengeReady = false;
    if ($publicReady && $upstreamReady && $enrollmentEnabled) {
        try {
            // Anonymous, fixed origin only; no token, cookies or redirects.
            $response = Http::timeout(8)
                ->connectTimeout(3)
                ->withoutRedirecting()
                ->withHeaders(['Accept' => 'application/json'])
                ->post('https://kmjtechno.com/agent/health', []);
            $challengeReady = $response->status() === 401;
        } catch (Throwable) {
            $challengeReady = false;
        }
    }
    $this->line('CODEBRIDGE_PUBLIC_AGENT_AUTH_CHALLENGE='.($challengeReady ? 'PASS' : 'FAIL'));
    $this->line('CODEBRIDGE_PAIRING_CONFIG='.($publicReady && $upstreamReady && $enrollmentEnabled && $challengeReady ? 'PREFLIGHT_PASS_NOT_DEVICE_READY' : 'BLOCKED'));
    $this->line('CODEBRIDGE_DEVICE_READY=NOT_ATTESTED_BY_THIS_COMMAND');

    return $publicReady && $upstreamReady && $enrollmentEnabled && $challengeReady
        ? Command::SUCCESS
        : Command::FAILURE;
})->purpose('Read-only, secret-free Home Office agent pairing configuration preflight');

Artisan::command('modelfabric:probe-cooldowns {--max=5}', function () {
    $maxOption = $this->option('max');
    $max = is_numeric($maxOption) ? max(1, min(20, (int) $maxOption)) : 5;
    $disabled = config('services.modelfabric.cooldown_probe_disabled', false) === true;

    /** @var list<AiProvider> $providers */
    $providers = AiProvider::query()
        ->where('enabled', true)
        ->orderBy('id')
        ->get()
        ->all();

    $manager = app(ProviderManager::class);
    $gateway = app(ModelFabricGateway::class);
    $prober = app(CooldownProbeService::class);

    $stats = $prober->probeHeuristicCooldowns(
        $providers,
        static fn (AiProvider $provider): bool => $manager->test($provider)->health === 'ok',
        maxPerPass: $max,
        disabled: $disabled,
    );

    $orgIds = [];
    foreach ($providers as $provider) {
        $orgIds[$provider->organization_id] = true;
    }
    foreach (array_keys($orgIds) as $organizationId) {
        $gateway->degradationStatus((string) $organizationId);
    }

    $this->line(sprintf(
        'MODELFABRIC_COOLDOWN_PROBE probed=%d recovered=%d skipped_authoritative=%d skipped_backoff=%d',
        $stats['probed'],
        $stats['recovered'],
        $stats['skipped_authoritative'],
        $stats['skipped_backoff'],
    ));

    return Command::SUCCESS;
})->purpose('Probe heuristically cooled ModelFabric providers for early recovery and refresh degradation state');

Schedule::command('modelfabric:refresh --auto-admit')->everySixHours()->withoutOverlapping();
Schedule::command('modelfabric:probe-cooldowns')->everyTwoMinutes()->withoutOverlapping(2);
