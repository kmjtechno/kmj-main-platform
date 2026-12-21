export interface BackupRetentionWindowProps {
    vaultName: string;
    retainedDays: number;
    targetDays: number;
}

export function BackupRetentionWindowCard({
    vaultName,
    retainedDays,
    targetDays,
}: BackupRetentionWindowProps) {
    const compliant = retainedDays >= targetDays && targetDays > 0;
    const statusCode = compliant
        ? 'RETENTION_COMPLIANT'
        : 'RETENTION_UNDER_TARGET';

    return (
        <section aria-label="Backup retention window" data-status={statusCode}>
            <h3>Backup Retention Window</h3>
            <p>Vault: {vaultName}</p>
            <p>Retained: {retainedDays}d</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
