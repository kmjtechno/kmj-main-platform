export interface ReleaseCanaryHealthProps {
    canarySha: string;
    errorRatePercent: number;
    latencyP95Ms: number;
}

export function ReleaseCanaryHealthCard({
    canarySha,
    errorRatePercent,
    latencyP95Ms,
}: ReleaseCanaryHealthProps) {
    const healthy = errorRatePercent < 1 && latencyP95Ms <= 400;
    const statusCode = healthy
        ? 'CANARY_HEALTH_PASS'
        : 'CANARY_HEALTH_DEGRADED';

    return (
        <section aria-label="Release canary health" data-status={statusCode}>
            <h3>Release Canary Health</h3>
            <p>Canary SHA: {canarySha}</p>
            <p>Latency P95: {latencyP95Ms}ms</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
