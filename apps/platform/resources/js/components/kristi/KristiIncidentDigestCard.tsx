export interface KristiIncidentDigestProps {
    openIncidents: number;
    criticalCount: number;
    lastCheckedLabel: string;
}

export function KristiIncidentDigestCard({
    openIncidents,
    criticalCount,
    lastCheckedLabel,
}: KristiIncidentDigestProps) {
    const hasOpen = openIncidents > 0 || criticalCount > 0;
    const statusCode = hasOpen ? 'ACTIVE_INCIDENTS_OPEN' : 'INCIDENTS_CLEAR';

    return (
        <section aria-label="Kristi incident digest" data-status={statusCode}>
            <h3>Kristi Incident Digest</h3>
            <p>Open Incidents: {openIncidents}</p>
            <p>Checked: {lastCheckedLabel}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
