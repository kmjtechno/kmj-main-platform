<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

use KMJ\MainPlatform\Catalog\Services\PlanCatalog;

/**
 * Owner-only requirements and canonical EdDSA-covered capability IDs.
 *
 * Only the verified owner-bound renewal may add these optional manifest IDs
 * to the KSLP v1 lease. Legacy read/write/execute and the 16-slot ceiling
 * remain unchanged. A signed declaration NEVER authorizes a device action:
 * recipes, source consent, foreground permissions, OS identity, separate
 * signing and physically measured evidence remain independent gates.
 */
final class CodeBridgeOwnerCapabilityCatalog
{
    public const MINIMUM_PARALLEL_ACCEPTANCE = 4;

    /** @return array{requiredConcurrentJobs:int,signedConcurrentJobsCeiling:int,capabilities:list<array{id:string,priority:string,label:string,acceptance:string,gate:string}>} */
    public static function requirements(): array
    {
        return [
            'requiredConcurrentJobs' => self::MINIMUM_PARALLEL_ACCEPTANCE,
            'signedConcurrentJobsCeiling' => PlanCatalog::CODEBRIDGE_OWNER_CONCURRENCY,
            'capabilities' => [
                self::item('autonomous_ai_coding', 'P0', 'Autonomous AI coding and build/test/repair', 'One real reviewed source change, build, repair and passing retest', 'OWNER_SIGNED_LEASE_AND_APPROVED_ZERO_COST_MODEL_AND_CODING_RECIPE'),
                self::item('parallel_execution', 'P0', 'Four independent parallel jobs', 'Four simultaneous independently leased jobs without file collisions', 'OWNER_SIGNED_CONCURRENCY_AND_DEVICE_RESOURCE_ADMISSION'),
                self::item('windows_desktop_automation', 'P0', 'Windows Qt desktop automation', 'Approved foreground Qt interaction and three resolution-specific screenshots', 'INTERACTIVE_DESKTOP_AND_EXACT_WINDOW_CONSENT'),
                self::item('windows_supervisor', 'P0', 'Windows native Supervisor and recovery', 'Attested process identity, reconnect, controlled restart and rollback', 'SIGNED_NATIVE_SUPERVISOR_AND_SCM_IDENTITY'),
                self::item('github_autonomous_workflow', 'P0', 'Protected GitHub branch, CI and repair', 'Exact-head checks and independent CODEOWNER review, then protected merge', 'GITHUB_SCOPED_GRANTS_AND_BRANCH_PROTECTION'),
                self::item('safe_powershell7_execution', 'P0', 'Approved PowerShell 7, CMake, MSBuild and CTest', 'Allowlisted commands with bounded logs, exit receipts and no arbitrary shell', 'PROJECT_SCOPED_APPROVED_COMMAND_PROFILES'),
                self::item('isolated_git_worktrees', 'P0', 'Isolated Git worktrees for multiple agents', 'Four independent clean lanes preserving every existing checkout', 'PATH_IDENTITY_AND_CLEAN_ISOLATED_LANE_PROOF'),
                self::item('visual_ui_regression', 'P1', 'Approved design-to-native UI visual regression', 'Real foreground screenshots compared to approved references', 'EXACT_WINDOW_CAPTURE_AND_APPROVED_BASELINE'),
                self::item('camera_projector_hardware_qa', 'P1', 'Camera, fisheye and multi-projector optical QA', 'Real captured rig/device identities, measured optical and mapping evidence', 'OWNER_IDLE_RIG_CONSENT_AND_MEASURED_HARDWARE_EVIDENCE'),
                self::item('automatic_error_repair', 'P1', 'Bounded compiler/Qt/test repair loops', 'Verified failing test, isolated patch, retest and review receipt', 'REVIEWED_REPAIR_RECIPE_AND_EXACT_HEAD_QA'),
                self::item('signed_windows_updater', 'P1', 'Signed Windows update and rollback', 'Verified package signature, process handoff and safe rollback', 'PINNED_SIGNING_KEY_AND_SIGNED_INSTALLATION_RECEIPT'),
                self::item('mission_control_fleet_sync', 'P1', 'Mission Control, fleet synchronization and recovery', 'Per-device signed activation, task ownership and reconnect evidence', 'AUTHENTICATED_DEVICE_RECEIPTS_AND_SIGNED_FLEET_ATTESTATION'),
            ],
        ];
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_column(self::requirements()['capabilities'], 'id');
    }

    /** @return array{id:string,priority:string,label:string,acceptance:string,gate:string} */
    private static function item(string $id, string $priority, string $label, string $acceptance, string $gate): array
    {
        return compact('id', 'priority', 'label', 'acceptance', 'gate');
    }
}
