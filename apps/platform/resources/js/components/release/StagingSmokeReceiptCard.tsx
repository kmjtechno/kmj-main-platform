export interface StagingSmokeReceiptProps {
    candidateSha: string;
    httpOk: boolean;
    migrationPassed: boolean;
    rollbackVerified: boolean;
}

export function StagingSmokeReceiptCard({
    candidateSha,
    httpOk,
    migrationPassed,
    rollbackVerified,
}: StagingSmokeReceiptProps) {
    const verified = httpOk && migrationPassed && rollbackVerified;
    const statusCode = verified
        ? 'STAGING_SMOKE_VERIFIED'
        : 'STAGING_SMOKE_UNVERIFIED';

    return (
        <section aria-label="Staging smoke receipt" data-status={statusCode}>
            <h3>Staging Smoke Receipt</h3>
            <p>Candidate: {candidateSha}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
