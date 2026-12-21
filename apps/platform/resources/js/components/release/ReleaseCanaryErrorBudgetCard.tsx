export interface ReleaseCanaryErrorBudgetProps {
    remainingPercent: number;
    minSafePercent: number;
}

export function ReleaseCanaryErrorBudgetCard({
    remainingPercent,
    minSafePercent,
}: ReleaseCanaryErrorBudgetProps) {
    const safe = remainingPercent >= minSafePercent;
    const status = safe ? 'ERROR_BUDGET_SAFE' : 'ERROR_BUDGET_EXHAUSTED';

    return (
        <section aria-label="Release Canary Error Budget">
            <h3>Release Canary Error Budget</h3>
            <p>Status: {status}</p>
            <p>Remaining: {remainingPercent}%</p>
            <p>Minimum safe: {minSafePercent}%</p>
        </section>
    );
}
