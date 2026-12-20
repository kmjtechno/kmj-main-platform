export interface BackupVerifyFreshnessProps {
    lastVerifyHoursAgo: number;
    maxHoursAllowed: number;
}

export function BackupVerifyFreshnessCard({
    lastVerifyHoursAgo,
    maxHoursAllowed,
}: BackupVerifyFreshnessProps) {
    const fresh = lastVerifyHoursAgo <= maxHoursAllowed;
    const status = fresh ? 'BACKUP_VERIFIED_FRESH' : 'BACKUP_VERIFY_STALE';

    return (
        <section aria-label="Backup Verify Freshness">
            <h3>Backup Verify Freshness</h3>
            <p>Status: {status}</p>
            <p>Last verify: {lastVerifyHoursAgo} h ago</p>
            <p>Max age: {maxHoursAllowed} h</p>
        </section>
    );
}
