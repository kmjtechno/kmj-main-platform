export interface AuditLogRetentionProps {
    retentionDays: number;
    requiredDays: number;
}

export function AuditLogRetentionCard({
    retentionDays,
    requiredDays,
}: AuditLogRetentionProps) {
    const compliant = retentionDays >= requiredDays;
    const status = compliant ? 'RETENTION_COMPLIANT' : 'RETENTION_SHORTFALL';

    return (
        <section aria-label="Audit Log Retention">
            <h3>Audit Log Retention</h3>
            <p>Status: {status}</p>
            <p>Retention: {retentionDays} days</p>
            <p>Required: {requiredDays} days</p>
        </section>
    );
}
