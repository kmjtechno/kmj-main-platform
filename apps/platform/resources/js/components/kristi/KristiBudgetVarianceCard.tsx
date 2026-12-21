export interface KristiBudgetVarianceProps {
    variancePercent: number;
    maxVariancePercent: number;
}

export function KristiBudgetVarianceCard({
    variancePercent,
    maxVariancePercent,
}: KristiBudgetVarianceProps) {
    const onTrack = variancePercent <= maxVariancePercent;
    const status = onTrack ? 'BUDGET_ON_TRACK' : 'BUDGET_VARIANCE_ALERT';

    return (
        <section aria-label="Kristi Budget Variance">
            <h3>Kristi Budget Variance</h3>
            <p>Status: {status}</p>
            <p>Variance: {variancePercent}%</p>
            <p>Limit: {maxVariancePercent}%</p>
        </section>
    );
}
