export interface ReleaseConfigHashProps {
    expectedHash: string;
    observedHash: string;
}

export function ReleaseConfigHashCard({
    expectedHash,
    observedHash,
}: ReleaseConfigHashProps) {
    const locked = expectedHash.length > 0 && expectedHash === observedHash;
    const status = locked ? 'CONFIG_HASH_LOCKED' : 'CONFIG_HASH_MISMATCH';

    return (
        <section aria-label="Release Config Hash">
            <h3>Release Config Hash</h3>
            <p>Status: {status}</p>
            <p>Expected: {expectedHash}</p>
            <p>Observed: {observedHash}</p>
        </section>
    );
}
