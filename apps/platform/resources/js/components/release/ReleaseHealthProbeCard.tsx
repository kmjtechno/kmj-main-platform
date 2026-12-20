export interface ReleaseHealthProbeProps {
    endpoint: string;
    latencyMs: number;
    healthy: boolean;
}

export function ReleaseHealthProbeCard({
    endpoint,
    latencyMs,
    healthy,
}: ReleaseHealthProbeProps) {
    const status = healthy ? 'HEALTH_PROBE_PASS' : 'HEALTH_PROBE_FAIL';

    return (
        <section aria-label="Release Health Probe">
            <h3>Release Health Probe</h3>
            <p>Status: {status}</p>
            <p>Endpoint: {endpoint}</p>
            <p>Latency: {latencyMs} ms</p>
        </section>
    );
}
