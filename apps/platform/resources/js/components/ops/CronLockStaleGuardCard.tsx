export interface CronLockStaleGuardProps {
    lockAgeMinutes: number;
    maxAgeMinutes: number;
}

export function CronLockStaleGuardCard({
    lockAgeMinutes,
    maxAgeMinutes,
}: CronLockStaleGuardProps) {
    const fresh = lockAgeMinutes <= maxAgeMinutes;
    const status = fresh ? 'CRON_LOCK_FRESH' : 'CRON_LOCK_STALE';

    return (
        <section aria-label="Cron Lock Stale Guard">
            <h3>Cron Lock Stale Guard</h3>
            <p>Status: {status}</p>
            <p>Lock age: {lockAgeMinutes} min</p>
            <p>Max age: {maxAgeMinutes} min</p>
        </section>
    );
}
