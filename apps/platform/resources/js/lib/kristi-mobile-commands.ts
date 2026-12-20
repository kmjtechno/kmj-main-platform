export type KristiMobileQuickCommand = {
    id: string;
    label: string;
    hint: string;
    capability: string;
};

export const KRISTI_MOBILE_QUICK_COMMANDS: KristiMobileQuickCommand[] = [
    {
        id: 'fleet-status',
        label: 'Fleet Status',
        hint: 'Check 8-project CodeBridge queue and slots',
        capability: 'fleet.status.read',
    },
    {
        id: 'revenue-pulse',
        label: 'Revenue Pulse',
        hint: 'Inspect confirmed orders and pending quotes',
        capability: 'revenue.summary.read',
    },
    {
        id: 'licensing-check',
        label: 'Licensing Check',
        hint: 'Review active entitlements and signer health',
        capability: 'licensing.status.read',
    },
    {
        id: 'release-gate',
        label: 'Release Gate',
        hint: 'Evaluate Tier C/D staging and production readiness',
        capability: 'release.production.activate',
    },
];
