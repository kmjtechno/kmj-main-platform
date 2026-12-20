export interface ReleaseSmokeLatencyProps {
    p95Ms: number;
    maxP95Ms: number;
}

export function ReleaseSmokeLatencyCard({
    p95Ms,
    maxP95Ms,
}: ReleaseSmokeLatencyProps) {
    const ok = p95Ms <= maxP95Ms;
    const status = ok ? 'SMOKE_LATENCY_OK' : 'SMOKE_LATENCY_SLOW';

    return (
        <section aria-label="Release Smoke Latency">
            <h3>Release Smoke Latency</h3>
            <p>Status: {status}</p>
            <p>p95: {p95Ms} ms</p>
            <p>Limit: {maxP95Ms} ms</p>
        </section>
    );
}
