const IST_OFFSET_MS = 330 * 60 * 1000;
const MONTHS = 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split(' ');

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
    const parsed = Date.parse(iso);
    if (Number.isNaN(parsed)) {
        return iso;
    }

    const ist = new Date(parsed + IST_OFFSET_MS);
    const day = String(ist.getUTCDate()).padStart(2, '0');
    const month = MONTHS[ist.getUTCMonth()];
    const hours24 = ist.getUTCHours();
    const hour = String(hours24 % 12 || 12).padStart(2, '0');
    const minutes = String(ist.getUTCMinutes()).padStart(2, '0');
    const period = hours24 >= 12 ? 'pm' : 'am';
    return `${day} ${month}, ${hour}:${minutes} ${period} IST`;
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
