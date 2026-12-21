export interface ReleaseEnvParityProps {
    matchedVars: number;
    requiredVars: number;
}

export function ReleaseEnvParityCard({
    matchedVars,
    requiredVars,
}: ReleaseEnvParityProps) {
    const synced = matchedVars === requiredVars && requiredVars > 0;
    const status = synced ? 'ENV_PARITY_VERIFIED' : 'ENV_PARITY_DRIFT';

    return (
        <section aria-label="Release Env Parity">
            <h3>Release Env Parity</h3>
            <p>Status: {status}</p>
            <p>Matched: {matchedVars}</p>
            <p>Required: {requiredVars}</p>
        </section>
    );
}
