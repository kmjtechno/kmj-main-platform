import { formatIstStamp } from './format-ist-date-time';

export type KristiAuditDecision = 'allow' | 'require_approval' | 'deny';

export interface KristiAuditEntry {
    id: string;
    capabilityId: string;
    riskTier: 'T0_READ' | 'T1_PROPOSE' | 'T2_SAFE_WRITE' | 'T3_PRIVILEGED';
    decision: KristiAuditDecision;
    actor: string;
    summary: string;
    recordedAtIso: string;
}

export function formatIstTimestamp(iso: string): string {
    return formatIstStamp(iso, iso);
}

export function filterKristiAuditEntries(
    entries: readonly KristiAuditEntry[],
    decisionFilter: KristiAuditDecision | 'all',
): KristiAuditEntry[] {
    if (decisionFilter === 'all') {
        return [...entries];
    }

    return entries.filter((entry) => entry.decision === decisionFilter);
}

export function countBlockedAuditEntries(
    entries: readonly KristiAuditEntry[],
): number {
    return entries.filter((entry) => entry.decision === 'deny').length;
}
