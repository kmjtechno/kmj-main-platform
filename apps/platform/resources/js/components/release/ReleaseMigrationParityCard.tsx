export interface ReleaseMigrationParityProps {
    schemaVersion: string;
    pendingMigrations: number;
    rollbackTested: boolean;
}

export function ReleaseMigrationParityCard({
    schemaVersion,
    pendingMigrations,
    rollbackTested,
}: ReleaseMigrationParityProps) {
    const passed = pendingMigrations === 0 && rollbackTested;
    const statusCode = passed
        ? 'MIGRATION_PARITY_PASS'
        : 'MIGRATION_PARITY_DRIFT';

    return (
        <section aria-label="Migration parity" data-status={statusCode}>
            <h3>Release Migration Parity</h3>
            <p>Schema: {schemaVersion}</p>
            <p>Pending: {pendingMigrations}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
