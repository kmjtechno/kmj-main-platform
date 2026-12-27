<?php

use App\Models\User;
use App\Services\CodeBridge\OAuth\OAuthServer;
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
            ])->toResponse($request);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        })->name('owner-plan');

        Route::get('fleet', function (Request $request, PlatformOwnerAccess $access, CodeBridgeCustomerDeviceDirectory $deviceDirectory, OAuthServer $oauth) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $search = trim((string) $request->query('q', ''));
            $orgsQuery = DB::table('organizations')
                ->orderByDesc('created_at')
                ->limit(100);
            if ($search !== '') {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $orgsQuery->where(function ($q) use ($like): void {
                    $q->where('name', 'like', $like)->orWhere('id', 'like', $like);
                });
            }

            $nowEpoch = time();
            $orgs = $orgsQuery->get(['id', 'name', 'created_at'])->map(function (object $org) use ($deviceDirectory, $nowEpoch): array {
                $tenant = (string) $org->id;
                $license = DB::table('kslp_licenses')
                    ->where('customer_id', $tenant)
                    ->where('product', 'KMJ_CODEBRIDGE')
                    ->where('status', 'active')
                    ->whereNull('revoked_at')
                    ->where('starts_at', '<=', now())
                    ->where('expires_at', '>', now())
                    ->oldest('created_at')
                    ->first(['plan', 'expires_at']);
                $activeDevices = DB::table('codebridge_device_credentials')
                    ->where('tenant_id', $tenant)
                    ->whereNull('revoked_at')
                    ->where('expires_at_epoch', '>', $nowEpoch)
                    ->count();
                $pendingPairings = DB::table('codebridge_device_pairings')
                    ->where('tenant_id', $tenant)
                    ->where('status', 'approved')
                    ->where('expires_at', '>', now())
                    ->count();

                return [
                    'id' => $tenant,
                    'name' => (string) $org->name,
                    'plan' => $license?->plan,
                    'license_expires_at' => $license?->expires_at ? (string) $license->expires_at : null,
                    'active_devices' => $activeDevices,
                    'pending_pairings' => $pendingPairings,
                    'devices' => $deviceDirectory->forTenant($tenant, $nowEpoch),
                ];
            })->values()->all();

            $summary = [
                'total_organizations' => DB::table('organizations')->count(),
                'active_devices' => DB::table('codebridge_device_credentials')
                    ->whereNull('revoked_at')
                    ->where('expires_at_epoch', '>', $nowEpoch)
                    ->count(),
                'pending_pairings' => DB::table('codebridge_device_pairings')
                    ->where('status', 'approved')
                    ->where('expires_at', '>', now())
                    ->count(),
                'active_licenses' => DB::table('kslp_licenses')
                    ->where('product', 'KMJ_CODEBRIDGE')
                    ->where('status', 'active')
                    ->whereNull('revoked_at')
                    ->where('expires_at', '>', now())
                    ->count(),
            ];

            $health = app(OwnerSystemHealthSnapshot::class)->capture();

            $response = Inertia::render('operator-codebridge-fleet', [
                'summary' => $summary,
                'organizations' => $orgs,
                'filters' => ['q' => $search],
                'endpoint' => $oauth->resource(),
                'gatewayHealth' => $health['rows']['codebridge'] ?? null,
            ])->toResponse($request);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        })->name('fleet');


        Route::post('licenses/owner-tier', function (Request $request, PlatformOwnerAccess $access, OrganizationDirectory $organizations, CodeBridgeOwnerTierService $service) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);
            $v = $request->validate([
                'license_id' => ['required', 'uuid'],
                'tenant_id' => ['required', 'string', 'regex:/\\A[A-Za-z0-9_-]{1,64}\\z/'],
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
                'tenant_id' => ['required', 'string', 'regex:/\\A[A-Za-z0-9_-]{1,64}\\z/'],
                'device_id' => ['required', 'string', 'regex:/\\A[A-Za-z0-9_-]{1,64}\\z/'],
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
                'tenant_id' => ['required', 'string', 'regex:/\\A[A-Za-z0-9_-]{1,64}\\z/'],
                'device_id' => ['required', 'string', 'regex:/\\A[A-Za-z0-9_-]{1,64}\\z/'],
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
                'tenant_id' => ['required', 'string', 'regex:/\\A[A-Za-z0-9_-]{1,64}\\z/'],
                'device_id' => ['required', 'string', 'regex:/\\A[A-Za-z0-9_-]{1,64}\\z/'],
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
    });
