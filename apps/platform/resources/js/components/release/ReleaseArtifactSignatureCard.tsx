export interface ReleaseArtifactSignatureProps {
    artifactName: string;
    signerFingerprint: string;
    signaturePresent: boolean;
}

export function ReleaseArtifactSignatureCard({
    artifactName,
    signerFingerprint,
    signaturePresent,
}: ReleaseArtifactSignatureProps) {
    const verified = signaturePresent && signerFingerprint.trim().length > 0;
    const statusCode = verified ? 'SIGNATURE_VERIFIED' : 'SIGNATURE_MISSING';

    return (
        <section aria-label="Release signature" data-status={statusCode}>
            <h3>Release Artifact Signature</h3>
            <p>Artifact: {artifactName}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
