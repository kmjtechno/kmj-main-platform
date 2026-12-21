export interface KristiSprintVelocityProps {
    sprintLabel: string;
    completedPrs: number;
    targetPrs: number;
}

export function KristiSprintVelocityCard({
    sprintLabel,
    completedPrs,
    targetPrs,
}: KristiSprintVelocityProps) {
    const onTarget = targetPrs > 0 && completedPrs >= targetPrs;
    const statusCode = onTarget
        ? 'VELOCITY_ON_TARGET'
        : 'VELOCITY_BELOW_TARGET';

    return (
        <section aria-label="Kristi sprint velocity" data-status={statusCode}>
            <h3>Kristi Sprint Velocity</h3>
            <p>Sprint: {sprintLabel}</p>
            <p>Completed PRs: {completedPrs}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
