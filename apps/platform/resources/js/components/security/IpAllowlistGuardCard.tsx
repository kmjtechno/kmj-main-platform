export interface IpAllowlistGuardProps {
    allowedCidrs: number;
    strictMode: boolean;
}

export function IpAllowlistGuardCard({
    allowedCidrs,
    strictMode,
}: IpAllowlistGuardProps) {
    const enforced = strictMode && allowedCidrs > 0;
    const status = enforced ? 'IP_ALLOWLIST_ENFORCED' : 'IP_ALLOWLIST_OPEN';

    return (
        <section aria-label="IP Allowlist Guard">
            <h3>IP Allowlist Guard</h3>
            <p>Status: {status}</p>
            <p>Allowed CIDRs: {allowedCidrs}</p>
        </section>
    );
}
