<?php

use App\Http\Controllers\CodeBridge\OwnerCommercialReadinessController;
use App\Models\User;
use App\Services\CodeBridge\OAuth\OAuthServer;
use App\Services\Licensing\CodeBridge\CodeBridgeCommercialReadinessSnapshot;
use App\Services\Licensing\CodeBridge\CodeBridgeCustomerDeviceDirectory;
use App\Services\Licensing\CodeBridge\CodeBridgeDeviceCredentialService;
use App\Services\Licensing\CodeBridge\CodeBridgeDeviceEnrollmentService;
use App\Services\Licensing\CodeBridge\CodeBridgeOwnerCapabilityCatalog;
use App\Services\Licensing\CodeBridge\CodeBridgeOwnerTierService;
use App\Services\Operations\OwnerSystemHealthSnapshot;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use KMJ\MainPlatform\Catalog\Services\PlanCatalog;
use KMJ\MainPlatform\Organizations\Services\OrganizationDirectory;

Route::middleware(['auth', 'verified', 'password.confirm'])
    ->prefix('operator/codebridge')
    ->name('operator.codebridge.')
    ->group(function (): void {
        Route::get('fleet', function (Request $request, PlatformOwnerAccess $access, OwnerSystemHealthSnapshot $healthSnapshot) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $now = time();
            $orgNames = DB::table('organizations')
                ->pluck('name', 'id')
                ->mapWithKeys(fn ($name, $id): array => [(string) $id => (string) $name])
                ->all();

            $rawDevices = DB::table('codebridge_device_credentials as c')
                ->leftJoin('kslp_licenses as l', 'l.id', '=', 'c.license_id')
                ->leftJoin('codebridge_device_pairings as p', function ($join): void {
                    $join->on('p.activation_id', '=', 'c.activation_id')
                        ->on('p.tenant_id', '=', 'c.tenant_id');
                })
                ->orderByDesc('c.expires_at_epoch')
                ->limit(250)
                ->get([
                    'c.device_id',
                    'c.tenant_id',
                    'c.license_id',
                    'c.revoked_at',
                    'c.expires_at_epoch',
                    'l.plan as license_plan',
                    'l.status as license_status',
                    'p.device_name',
                    'p.platform',
                    'p.arch',
                    'p.project_id',
                    'p.project_name',
                ]);

            $activeDevices = 0;
            $revokedDevices = 0;
            $expiredDevices = 0;
            $tenantSet = [];

            $devices = $rawDevices->map(function (object $row) use ($now, $orgNames, &$activeDevices, &$revokedDevices, &$expiredDevices, &$tenantSet): array {
                $tenantId = (string) $row->tenant_id;
                $tenantSet[$tenantId] = true;
                $expiresAtEpoch = (int) ($row->expires_at_epoch ?? 0);

                if ($row->revoked_at !== null) {
                    $credentialStatus = 'revoked';
                    $revokedDevices++;
                } elseif ($expiresAtEpoch <= $now) {
                    $credentialStatus = 'expired';
                    $expiredDevices++;
                } else {
                    $credentialStatus = 'active';
                    $activeDevices++;
                }

                return [
                    'deviceId' => (string) $row->device_id,
                    'deviceName' => is_string($row->device_name) && $row->device_name !== '' ? $row->device_name : (string) $row->device_id,
                    'tenantId' => $tenantId,
                    'organizationName' => $orgNames[$tenantId] ?? $tenantId,
                    'plan' => is_string($row->license_plan) ? $row->license_plan : null,
                    'licenseStatus' => is_string($row->license_status) ? $row->license_status : null,
                    'platform' => is_string($row->platform) ? $row->platform : null,
                    'arch' => is_string($row->arch) ? $row->arch : null,
                    'projectName' => is_string($row->project_name) && $row->project_name !== '' ? $row->project_name : (is_string($row->project_id) ? $row->project_id : null),
                    'credentialStatus' => $credentialStatus,
                    'heartbeatStatus' => 'not_verified',
                    'expiresAt' => $expiresAtEpoch > 0 ? gmdate('c', $expiresAtEpoch) : null,
                    'revokedAt' => is_string($row->revoked_at) ? $row->revoked_at : null,
                ];
            })->values()->all();

            $activeLicenses = DB::table('kslp_licenses')
                ->where('product', 'KMJ_CODEBRIDGE')
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->where('starts_at', '<=', now())
                ->where('expires_at', '>', now())
                ->count();

            $health = $healthSnapshot->capture();
            $gatewayHealth = $health['rows']['codebridge'] ?? [
                'status' => 'unverified',
                'label' => 'Gateway unverified',
                'detail' => 'No live gateway probe available.',
                'observed_at' => null,
            ];

            $response = Inertia::render('operator-codebridge-fleet', [
                'summary' => [
                    'totalOrganizations' => count($tenantSet),
                    'activeLicenses' => $activeLicenses,
                    'totalDevices' => count($devices),
                    'activeDevices' => $activeDevices,
                    'revokedDevices' => $revokedDevices,
                    'expiredDevices' => $expiredDevices,
                ],
                'gatewayHealth' => $gatewayHealth,
                'devices' => $devices,
            ])->toResponse($request);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        })->name('fleet');

        Route::get('owner-plan', function (Request $request, PlatformOwnerAccess $access, OrganizationDirectory $organizations, CodeBridgeCustomerDeviceDirectory $deviceDirectory, OAuthServer $oauth) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $ownedOrganizations = collect($organizations->forUser((int) $user->id))
                ->filter(fn (array $org): bool => $organizations->userCanManage((int) $user->id, $org['id']))
                ->values();
            $ownedTenants = $ownedOrganizations->pluck('id')->all();

            $licenses = $ownedTenants === [] ? collect() : DB::table('kslp_licenses')
                ->whereIn('customer_id', $ownedTenants)
                ->where('product', 'KMJ_CODEBRIDGE')
                ->orderByDesc('created_at')
                ->get(['id', 'customer_id', 'plan', 'status', 'expires_at', 'revoked_at']);

            $controls = $ownedOrganizations->map(function (array $organization) use ($deviceDirectory): array {
                $tenant = (string) $organization['id'];
                $license = DB::table('kslp_licenses')
                    ->where('customer_id', $tenant)
                    ->where('product', 'KMJ_CODEBRIDGE')
                    ->where('status', 'active')
                    ->whereNull('revoked_at')
                    ->where('starts_at', '<=', now())
                    ->where('expires_at', '>', now())
                    ->oldest('created_at')
                    ->first(['plan']);
                $plan = $license === null ? null : DB::table('plans')
                    ->where('code', 'codebridge.'.$license->plan)
                    ->where('status', 'active')
                    ->first(['limits']);
                $limits = $plan && is_string($plan->limits) ? json_decode($plan->limits, true) : null;

                return [
                    'id' => $tenant,
                    'name' => (string) $organization['name'],
                    'plan' => $license?->plan,
                    'canManage' => $license !== null,
                    'deviceLimit' => is_array($limits) && is_int($limits['devices'] ?? null) ? $limits['devices'] : null,
                    'managedCount' => DB::table('codebridge_device_credentials')
                        ->where('tenant_id', $tenant)
                        ->whereNull('revoked_at')
                        ->where('expires_at_epoch', '>', time())
                        ->count(),
                    // This existing directory returns safe metadata only and
                    // deliberately reports heartbeat as not_verified.
                    'devices' => $deviceDirectory->forTenant($tenant, time()),
                ];
            })->all();

            $response = Inertia::render('operator-codebridge-owner', [
                'organizations' => $controls,
                'endpoint' => $oauth->resource(),
                'licenses' => $licenses,
                'limits' => ['devices' => PlanCatalog::CODEBRIDGE_OWNER_DEVICES, 'concurrent_jobs' => PlanCatalog::CODEBRIDGE_OWNER_CONCURRENCY],
                'ownerCapabilityRequirements' => CodeBridgeOwnerCapabilityCatalog::requirements(),
                'commercialReadiness' => CodeBridgeCommercialReadinessSnapshot::build(time()),
            ])->toResponse($request);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        })->name('owner-plan');

        Route::post('licenses/owner-tier', function (Request $request, PlatformOwnerAccess $access, OrganizationDirectory $organizations, CodeBridgeOwnerTierService $service) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);
            $v = $request->validate([
                'license_id' => ['required', 'uuid'],
                'tenant_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/'],
                'confirm' => ['required', 'in:UPGRADE_CODEBRIDGE_OWNER'],
            ]);
            // A platform owner may upgrade only a CodeBridge license owned by their
            // own organization; knowing another tenant's license ID is insufficient.
            abort_unless($organizations->userCanManage((int) $user->id, $v['tenant_id']), 403);

            try {
                $result = $service->upgrade(
                    $v['license_id'],
                    $v['tenant_id'],
                    'platform-owner:'.$user->getKey(),
                );
                if ($request->header('X-Inertia')) {
                    return redirect()->route('operator.codebridge.owner-plan');
                }

                return response()->json($result)->header('Cache-Control', 'no-store');
            } catch (DomainException $e) {
                if ($request->header('X-Inertia')) {
                    return back()->withErrors(['license_id' => $e->getMessage()]);
                }

                return response()->json(['error' => $e->getMessage()], 409)->header('Cache-Control', 'no-store');
            }
        })->name('licenses.owner-tier');

        Route::post('devices/enroll', function (Request $request, PlatformOwnerAccess $access, OrganizationDirectory $organizations, CodeBridgeDeviceEnrollmentService $service) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);
            $v = $request->validate([
                'license_id' => ['required', 'uuid'],
                'activation_id' => ['required', 'uuid'],
                'tenant_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/'],
                'device_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/'],
            ]);
            abort_unless($organizations->userCanManage((int) $user->id, $v['tenant_id']), 403);
            abort_unless(DB::table('kslp_licenses')->where('id', $v['license_id'])->where('customer_id', $v['tenant_id'])->where('product', 'KMJ_CODEBRIDGE')->exists(), 404);

            try {
                $result = $service->enroll($v['license_id'], $v['activation_id'], $v['tenant_id'], $v['device_id'], time());

                return response()->json($result, 201)->header('Cache-Control', 'no-store');
            } catch (DomainException $e) {
                return response()->json(['error' => $e->getMessage()], 409)->header('Cache-Control', 'no-store');
            }
        })->name('devices.enroll');

        Route::post('devices/rotate', function (Request $request, PlatformOwnerAccess $access, OrganizationDirectory $organizations, CodeBridgeDeviceCredentialService $service) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);
            $v = $request->validate([
                'license_id' => ['required', 'uuid'],
                'tenant_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/'],
                'device_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/'],
            ]);
            abort_unless($organizations->userCanManage((int) $user->id, $v['tenant_id']), 403);
            abort_unless(DB::table('kslp_licenses')->where('id', $v['license_id'])->where('customer_id', $v['tenant_id'])->where('product', 'KMJ_CODEBRIDGE')->exists(), 404);

            try {
                return response()->json($service->rotate($v['license_id'], $v['tenant_id'], $v['device_id'], time()))
                    ->header('Cache-Control', 'no-store');
            } catch (DomainException $e) {
                return response()->json(['error' => $e->getMessage()], 409)->header('Cache-Control', 'no-store');
            }
        })->name('devices.rotate');

        Route::post('devices/revoke', function (Request $request, PlatformOwnerAccess $access, OrganizationDirectory $organizations, CodeBridgeDeviceCredentialService $service) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);
            $v = $request->validate([
                'license_id' => ['required', 'uuid'],
                'tenant_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/'],
                'device_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/'],
            ]);
            abort_unless($organizations->userCanManage((int) $user->id, $v['tenant_id']), 403);
            abort_unless(DB::table('kslp_licenses')->where('id', $v['license_id'])->where('customer_id', $v['tenant_id'])->where('product', 'KMJ_CODEBRIDGE')->exists(), 404);

            try {
                $service->revoke($v['license_id'], $v['tenant_id'], $v['device_id'], time());

                return response()->json(['revoked' => true])->header('Cache-Control', 'no-store');
            } catch (DomainException $e) {
                return response()->json(['error' => $e->getMessage()], 409)->header('Cache-Control', 'no-store');
            }
        })->name('devices.revoke');

        Route::get('commercial-readiness', OwnerCommercialReadinessController::class)
            ->name('commercial-readiness');
    });
