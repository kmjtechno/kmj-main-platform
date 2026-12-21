export interface ReleaseColdStartProps {
    bootMs: number;
    maxBootMs: number;
}

export function ReleaseColdStartCard({
    bootMs,
    maxBootMs,
}: ReleaseColdStartProps) {
    const fast = bootMs <= maxBootMs;
    const status = fast ? 'COLD_START_FAST' : 'COLD_START_SLOW';

    return (
        <section aria-label="Release Cold Start">
            <h3>Release Cold Start</h3>
            <p>Status: {status}</p>
            <p>Boot time: {bootMs} ms</p>
            <p>Limit: {maxBootMs} ms</p>
        </section>
    );
}
