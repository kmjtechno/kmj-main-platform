export interface ReleaseFeatureFlagGuardProps {
    verifiedFlags: number;
    requiredFlags: number;
}

export function ReleaseFeatureFlagGuardCard({
    verifiedFlags,
    requiredFlags,
}: ReleaseFeatureFlagGuardProps) {
    const verified = verifiedFlags >= requiredFlags;
    const status = verified ? 'FLAGS_VERIFIED' : 'FLAGS_UNVERIFIED';

    return (
        <section aria-label="Release Feature Flag Guard">
            <h3>Release Feature Flag Guard</h3>
            <p>Status: {status}</p>
            <p>Verified: {verifiedFlags}</p>
            <p>Required: {requiredFlags}</p>
        </section>
    );
}
