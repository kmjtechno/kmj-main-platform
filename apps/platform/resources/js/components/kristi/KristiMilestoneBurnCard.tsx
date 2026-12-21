export interface KristiMilestoneBurnProps {
    completedPoints: number;
    targetPoints: number;
}

export function KristiMilestoneBurnCard({
    completedPoints,
    targetPoints,
}: KristiMilestoneBurnProps) {
    const onPace = completedPoints >= targetPoints;
    const status = onPace ? 'BURN_RATE_ON_PACE' : 'BURN_RATE_SLIPPING';

    return (
        <section aria-label="Kristi Milestone Burn">
            <h3>Kristi Milestone Burn</h3>
            <p>Status: {status}</p>
            <p>Completed: {completedPoints}</p>
            <p>Target: {targetPoints}</p>
        </section>
    );
}
