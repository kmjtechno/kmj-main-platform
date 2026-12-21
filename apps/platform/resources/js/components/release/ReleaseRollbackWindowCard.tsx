export interface ReleaseRollbackWindowProps {
    previousRelease: string;
    minutesElapsed: number;
    windowMinutes: number;
}

export function ReleaseRollbackWindowCard({
    previousRelease,
    minutesElapsed,
    windowMinutes,
}: ReleaseRollbackWindowProps) {
    const open = minutesElapsed >= 0 && minutesElapsed <= windowMinutes;
    const statusCode = open
        ? 'ROLLBACK_WINDOW_OPEN'
        : 'ROLLBACK_WINDOW_EXPIRED';

    return (
        <section aria-label="Release rollback window" data-status={statusCode}>
            <h3>Release Rollback Window</h3>
            <p>Previous: {previousRelease}</p>
            <p>Elapsed: {minutesElapsed}m</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
