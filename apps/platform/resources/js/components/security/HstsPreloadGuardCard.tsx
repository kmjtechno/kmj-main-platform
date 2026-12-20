export interface HstsPreloadGuardProps {
    maxAgeSeconds: number;
    includeSubDomains: boolean;
    preload: boolean;
}

export function HstsPreloadGuardCard({
    maxAgeSeconds,
    includeSubDomains,
    preload,
}: HstsPreloadGuardProps) {
    const ready = maxAgeSeconds >= 31536000 && includeSubDomains && preload;
    const status = ready ? 'HSTS_PRELOAD_READY' : 'HSTS_PRELOAD_MISSING';

    return (
        <section aria-label="HSTS Preload Guard">
            <h3>HSTS Preload Guard</h3>
            <p>Status: {status}</p>
            <p>Max age: {maxAgeSeconds} s</p>
        </section>
    );
}
