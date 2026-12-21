export interface ReleaseChecksumAttestationProps {
    releaseTag: string;
    expectedDigest: string;
    observedDigest: string;
}

export function ReleaseChecksumAttestationCard({
    releaseTag,
    expectedDigest,
    observedDigest,
}: ReleaseChecksumAttestationProps) {
    const matched =
        expectedDigest.length > 0 && expectedDigest === observedDigest;
    const statusCode = matched ? 'CHECKSUM_ATTESTED' : 'CHECKSUM_MISMATCH';

    return (
        <section aria-label="Release checksum" data-status={statusCode}>
            <h3>Release Checksum Attestation</h3>
            <p>Release: {releaseTag}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
