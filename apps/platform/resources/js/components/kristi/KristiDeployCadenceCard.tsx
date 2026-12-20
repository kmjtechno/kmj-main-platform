export interface KristiDeployCadenceProps {
    weeklyDeploys: number;
    targetDeploys: number;
}

export function KristiDeployCadenceCard({
    weeklyDeploys,
    targetDeploys,
}: KristiDeployCadenceProps) {
    const onTarget = weeklyDeploys >= targetDeploys;
    const status = onTarget ? 'CADENCE_ON_TARGET' : 'CADENCE_BELOW_TARGET';

    return (
        <section aria-label="Kristi Deploy Cadence">
            <h3>Kristi Deploy Cadence</h3>
            <p>Status: {status}</p>
            <p>Weekly deploys: {weeklyDeploys}</p>
            <p>Target: {targetDeploys}</p>
        </section>
    );
}
