export interface CspHeaderEnforcementProps {
    hostName: string;
    enforced: boolean;
    violationCount: number;
}

export function CspHeaderEnforcementCard({
    hostName,
    enforced,
    violationCount,
}: CspHeaderEnforcementProps) {
    const statusCode = enforced
        ? 'CSP_POLICY_ENFORCED'
        : 'CSP_POLICY_REPORT_ONLY';

    return (
        <section aria-label="CSP header enforcement" data-status={statusCode}>
            <h3>CSP Header Enforcement</h3>
            <p>Host: {hostName}</p>
            <p>Violations: {violationCount}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
