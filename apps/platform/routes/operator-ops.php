<?php

use App\Models\OperatorActionAudit;
use App\Models\User;
use App\Services\Events\OutboxHealthSnapshot;
use App\Services\Operations\CodeBridgeStageDispatcher;
use App\Services\Operations\DeliveryControlRequestQueue;
use App\Services\Operations\EliteActivationIntentQueue;
use App\Services\Operations\EliteAdmissionIntentQueue;
use App\Services\Operations\EliteReleasePrepareIntentQueue;
use App\Services\Operations\EliteReleaseReadinessSnapshot;
use App\Services\Operations\MigrationStatusSnapshot;
use App\Services\Operations\OperationalReadinessSnapshot;
use App\Services\Operations\OperatorActionRunner;
use App\Services\Operations\ReleaseContractCatalog;
use App\Services\Operations\ServerMetricsSnapshot;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth', 'verified', 'password.confirm'])
    ->prefix('operator')
    ->name('operator.')
    ->group(function (): void {
        Route::get('ops', function (
            Request $request,
            PlatformOwnerAccess $access,
            ServerMetricsSnapshot $metrics,
            OperationalReadinessSnapshot $readiness,
            EliteReleaseReadinessSnapshot $eliteRelease,
            CodeBridgeStageDispatcher $codebridgeStage,
            OutboxHealthSnapshot $outboxHealth,
            EliteReleasePrepareIntentQueue $prepareQueue,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            try {
                $recentActions = OperatorActionAudit::query()
                    ->latest('id')
                    ->limit(20)
                    ->get(['id', 'actor_user_id', 'action', 'outcome', 'created_at'])
                    ->map(fn (OperatorActionAudit $event): array => [
                        'id' => $event->getKey(),
                        'actor_user_id' => $event->getAttribute('actor_user_id'),
                        'action' => $event->getAttribute('action'),
                        'outcome' => $event->getAttribute('outcome'),
                        'created_at' => $event->getAttribute('created_at')?->toISOString(),
                    ])
                    ->all();
            } catch (Throwable $exception) {
                report($exception);
                $recentActions = [];
            }

            try {
                $snapshot = $metrics->capture();
            } catch (Throwable $exception) {
                report($exception);
                $snapshot = [
                    'captured_at' => now()->toIso8601String(),
                    'environment' => app()->environment(),
                    'deployed_sha' => null,
                    'cpu' => [
                        'cores' => 0,
                        'load_1m' => 0.0,
                        'load_5m' => 0.0,
                        'load_15m' => 0.0,
                        'load_percent_estimate' => 0.0,
                    ],
                    'memory' => [
                        'total_bytes' => 0,
                        'used_bytes' => 0,
                        'available_bytes' => 0,
                        'used_percent' => 0.0,
                    ],
                    'disk' => [
                        'total_bytes' => 0,
                        'used_bytes' => 0,
                        'free_bytes' => 0,
                        'used_percent' => 0.0,
                    ],
                    'uptime_seconds' => null,
                    'php' => [
                        'memory_usage_bytes' => memory_get_usage(true),
                        'memory_peak_bytes' => memory_get_peak_usage(true),
                        'memory_limit' => (string) ini_get('memory_limit'),
                    ],
                    'database' => ['status' => 'degraded'],
                    'failed_jobs' => 0,
                    'queue_restart_at' => null,
                ];
            }

            try {
                $readinessSnapshot = $readiness->capture($snapshot);
            } catch (Throwable $exception) {
                report($exception);
                $missingBackup = [
                    'status' => 'unavailable',
                    'completed_at' => null,
                    'age_hours' => null,
                    'max_age_hours' => 0,
                    'git_sha' => null,
                ];
                $readinessSnapshot = [
                    'deployment' => [
                        'status' => 'degraded',
                        'deployed_sha' => $snapshot['deployed_sha'] ?? null,
                        'database_status' => $snapshot['database']['status'] ?? 'unknown',
                        'evidence' => 'runtime_probe_failed',
                    ],
                    'backups' => [
                        'daily' => $missingBackup,
                        'weekly' => $missingBackup,
                        'monthly' => $missingBackup,
                    ],
                    'autonomous_worker' => [
                        'status' => 'external_unobserved',
                        'source' => 'github_actions',
                        'execution_gate' => 'unknown',
                        'write_gate' => 'unknown',
                        'live_run_observed' => false,
                    ],
                    'free_ai_router' => [
                        'status' => 'unavailable',
                        'policy' => 'verified_zero_only',
                        'configured_provider_count' => 0,
                        'configured_providers' => [],
                        'live_route_observed' => false,
                        'paid_fallback' => false,
                    ],
                    'compliance_guard' => [
                        'status' => 'degraded',
                        'mode' => 'fail_closed',
                        'provider_policy_enforcement' => 'not_enabled',
                        'legal_interpretation' => false,
                        'signals' => [],
                    ],
                ];
            }

            try {
                $outboxSnapshot = $outboxHealth->capture(8);
            } catch (Throwable $exception) {
                report($exception);
                $outboxSnapshot = [
                    'status' => 'degraded',
                    'max_attempts' => 8,
                    'pending' => 0,
                    'due' => 0,
                    'retrying' => 0,
                    'exhausted' => 0,
                    'published' => 0,
                    'recent_exhausted' => [],
                ];
            }

            // Root-side evidence is optional. No owner Ops request ever
            // mints release approval or invokes privileged deployment.
            try {
                $eliteReleaseSnapshot = $eliteRelease->capture();
            } catch (Throwable $exception) {
                report($exception);
                $eliteReleaseSnapshot = ['status' => 'unavailable', 'reason' => 'RECEIPT_PROBE_FAILED'];
            }

            return Inertia::render('operator-ops', [
                'snapshot' => $snapshot,
                'readiness' => $readinessSnapshot,
                'eliteRelease' => $eliteReleaseSnapshot,
                'codebridgeStage' => $codebridgeStage->snapshot(),
                'releasePrepare' => [
                    'main_head' => $prepareQueue->mainHead(),
                    'status' => $prepareQueue->status(),
                ],
                'outbox' => $outboxSnapshot,
                'recentActions' => $recentActions,
            ]);
        })->name('ops.index');

        Route::post('ops/actions/codebridge-stage', function (
            Request $request,
            PlatformOwnerAccess $access,
            CodeBridgeStageDispatcher $dispatcher,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);
            $request->validate([
                'confirmation' => ['required', 'in:STAGE_CODEBRIDGE_MAIN'],
            ]);

            try {
                $dispatcher->request($user);
            } catch (RuntimeException $exception) {
                // No upstream response contents, tokens or bearer headers
                // are ever reflected in a web error.
                abort(409, 'CodeBridge staging blocked. Check signed Release Center status and configuration.');
            }

            return redirect()->route('operator.ops.index')
                ->with('success', 'Staging request accepted. CI and receipt verification remain pending.');
        })->middleware('throttle:2,1')->name('ops.codebridge-stage');

        // Read-only: lists the checked-in release contracts. It starts nothing and writes nothing.
        Route::get('release-center', function (
            Request $request,
            PlatformOwnerAccess $access,
            ReleaseContractCatalog $catalog,
            ServerMetricsSnapshot $metrics,
            EliteReleaseReadinessSnapshot $eliteRelease,
            MigrationStatusSnapshot $migrations,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            // Advisory only: this server's own deployed SHA and the root preflight receipt. Neither is proof of
            // a release and neither can start one.
            try {
                $deployedSha = $metrics->capture()['deployed_sha'] ?? null;
            } catch (Throwable $exception) {
                report($exception);
                $deployedSha = null;
            }
            try {
                $receipt = $eliteRelease->capture();
            } catch (Throwable $exception) {
                report($exception);
                $receipt = ['status' => 'unavailable', 'reason' => 'RECEIPT_PROBE_FAILED'];
            }

            return Inertia::render('operator-release-center', [
                'migrations' => $migrations->capture(),
                'catalog' => $catalog->load(),
                'live' => [
                    'main-platform' => [
                        'deployed_sha' => is_string($deployedSha) && preg_match('/\A[0-9a-f]{40}\z/D', $deployedSha) === 1 ? $deployedSha : null,
                        'readiness_status' => (string) ($receipt['status'] ?? 'unavailable'),
                        'readiness_reason' => (string) ($receipt['reason'] ?? 'unobserved'),
                        'approved_sha' => $receipt['approved_sha'] ?? null,
                    ],
                ],
            ]);
        })->name('release-center.index');

        Route::post('ops/actions/queue-restart', function (
            Request $request,
            PlatformOwnerAccess $access,
            OperatorActionRunner $actions,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);
            $actions->restartQueueWorkers($user);

            return redirect()->route('operator.ops.index');
        })->name('ops.queue-restart');

        Route::post('ops/actions/delivery-control', function (
            Request $request,
            PlatformOwnerAccess $access,
            DeliveryControlRequestQueue $controls,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $validated = $request->validate([
                'action' => ['required', 'string', 'in:dispatch_worker,requeue_safe_issue,rerun_failed_ci'],
                'issue_number' => ['required_if:action,requeue_safe_issue', 'nullable', 'integer', 'min:1'],
                'run_id' => ['required_if:action,rerun_failed_ci', 'nullable', 'integer', 'min:1'],
            ]);

            $controls->enqueue(
                $user,
                $validated['action'],
                isset($validated['issue_number']) ? (int) $validated['issue_number'] : null,
                isset($validated['run_id']) ? (int) $validated['run_id'] : null,
            );

            return redirect()->route('operator.ops.index');
        })->name('ops.delivery-control');

        Route::post('ops/actions/release-activation-intent', function (
            Request $request,
            PlatformOwnerAccess $access,
            EliteActivationIntentQueue $queue,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $validated = $request->validate([
                'approved_sha' => ['required', 'string', 'regex:/\A[a-f0-9]{40}\z/D'],
                'expected_current_release' => ['required', 'string', 'regex:/\Aplatform-[a-f0-9]{12}\z/D'],
                'confirmation' => ['required', 'in:REQUEST_APPROVED_PRODUCTION_RELEASE'],
            ]);

            try {
                $queue->enqueue(
                    $user,
                    $validated['approved_sha'],
                    $validated['expected_current_release'],
                    $validated['confirmation'],
                );
            } catch (RuntimeException $exception) {
                // Inertia expects a redirect with validation errors, not an HTML
                // exception page. Preserve the conflict for non-Inertia clients.
                if ($request->header('X-Inertia') === 'true') {
                    return redirect()->route('operator.ops.index')->withErrors([
                        'release_intent' => 'Request not queued. A request may already be pending or the trusted release state may have changed. Check release readiness before retrying.',
                    ]);
                }

                abort(409, 'Trusted release preflight or pending request must be reconciled.');
            }

            // Accepted into a local intent inbox is NOT an activation claim.
            return redirect()->route('operator.ops.index');
        })->name('ops.release-activation-intent');

        Route::post('ops/actions/release-admission-intent', function (
            Request $request,
            PlatformOwnerAccess $access,
            EliteAdmissionIntentQueue $queue,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $validated = $request->validate([
                'approved_sha' => ['required', 'string', 'regex:/\A[a-f0-9]{40}\z/D'],
                'expected_current_release' => ['required', 'string', 'regex:/\Aplatform-[a-f0-9]{12}\z/D'],
                'confirmation' => ['required', 'in:REQUEST_RELEASE_ADMISSION'],
                'owner_authenticated_qa_attested' => ['required', 'accepted'],
            ]);

            try {
                $queue->enqueue(
                    $user,
                    $validated['approved_sha'],
                    $validated['expected_current_release'],
                    $validated['confirmation'],
                    true,
                );
            } catch (RuntimeException $exception) {
                // Inertia expects a redirect with validation errors, not an HTML
                // exception page. Preserve the conflict for non-Inertia clients.
                if ($request->header('X-Inertia') === 'true') {
                    return redirect()->route('operator.ops.index')->withErrors([
                        'release_intent' => 'Request not queued. A request may already be pending or the trusted release state may have changed. Check release readiness before retrying.',
                    ]);
                }

                abort(409, 'Trusted release preflight or pending request must be reconciled.');
            }

            // An intent in the inbox is NOT an admission and NOT an activation.
            return redirect()->route('operator.ops.index');
        })->name('ops.release-admission-intent');

        Route::post('ops/actions/release-prepare-intent', function (
            Request $request,
            PlatformOwnerAccess $access,
            EliteReleasePrepareIntentQueue $queue,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $validated = $request->validate([
                'approved_sha' => ['required', 'string', 'regex:/\A[a-f0-9]{40}\z/D'],
                'confirmation' => ['required', 'in:REQUEST_RELEASE_PREPARE'],
                'owner_backup_rollback_attested' => ['required', 'accepted'],
                'migrate_after_activation_accepted' => ['required', 'accepted'],
            ]);

            try {
                $queue->enqueue($user, $validated['approved_sha'], $validated['confirmation'], true, true);
            } catch (RuntimeException $exception) {
                if ($request->header('X-Inertia') === 'true') {
                    return redirect()->route('operator.ops.index')->withErrors([
                        'release_intent' => 'Prepare request not queued. The candidate may have changed or a prepare request may already be pending. Check release readiness before retrying.',
                    ]);
                }

                abort(409, 'The shown SHA is stale or a prepare request is already pending.');
            }

            // An intent in the inbox is NOT an approval, NOT a stage proof and NOT an activation.
            return redirect()->route('operator.ops.index');
        })->name('ops.release-prepare-intent');
    });
