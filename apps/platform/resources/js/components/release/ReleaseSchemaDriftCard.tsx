export interface ReleaseSchemaDriftProps {
    pendingMigrations: number;
    driftDetected: boolean;
}

export function ReleaseSchemaDriftCard({
    pendingMigrations,
    driftDetected,
}: ReleaseSchemaDriftProps) {
    const clean = pendingMigrations === 0 && !driftDetected;
    const status = clean ? 'SCHEMA_IN_SYNC' : 'SCHEMA_DRIFT_ALERT';

    return (
        <section aria-label="Release Schema Drift">
            <h3>Release Schema Drift</h3>
            <p>Status: {status}</p>
            <p>Pending migrations: {pendingMigrations}</p>
        </section>
    );
}
