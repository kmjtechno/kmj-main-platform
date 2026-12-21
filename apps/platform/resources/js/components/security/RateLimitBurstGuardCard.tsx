export interface RateLimitBurstGuardProps {
    burstCapPerSec: number;
    guardEnabled: boolean;
}

export function RateLimitBurstGuardCard({
    burstCapPerSec,
    guardEnabled,
}: RateLimitBurstGuardProps) {
    const active = guardEnabled && burstCapPerSec > 0;
    const status = active ? 'BURST_GUARD_ACTIVE' : 'BURST_GUARD_DISABLED';

    return (
        <section aria-label="Rate Limit Burst Guard">
            <h3>Rate Limit Burst Guard</h3>
            <p>Status: {status}</p>
            <p>Burst cap: {burstCapPerSec}/s</p>
        </section>
    );
}
