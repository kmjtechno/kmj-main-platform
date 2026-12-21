export interface AuditLogIntegrityGuardProps {
    ledgerName: string;
    chainVerified: boolean;
    entryCount: number;
}

export function AuditLogIntegrityGuardCard({
    ledgerName,
    chainVerified,
    entryCount,
}: AuditLogIntegrityGuardProps) {
    const statusCode = chainVerified
        ? 'AUDIT_CHAIN_VERIFIED'
        : 'AUDIT_CHAIN_BROKEN';

    return (
        <section aria-label="Audit log integrity" data-status={statusCode}>
            <h3>Audit Log Integrity Guard</h3>
            <p>Ledger: {ledgerName}</p>
            <p>Entries: {entryCount}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
