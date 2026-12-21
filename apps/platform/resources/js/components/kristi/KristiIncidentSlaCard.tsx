export interface KristiIncidentSlaProps {
    ackMinutes: number;
    targetMinutes: number;
}

export function KristiIncidentSlaCard({
    ackMinutes,
    targetMinutes,
}: KristiIncidentSlaProps) {
    const withinSla = ackMinutes <= targetMinutes;
    const status = withinSla ? 'INCIDENT_SLA_MET' : 'INCIDENT_SLA_BREACH';

    return (
        <section aria-label="Kristi Incident SLA">
            <h3>Kristi Incident SLA</h3>
            <p>Status: {status}</p>
            <p>Ack time: {ackMinutes} min</p>
            <p>SLA target: {targetMinutes} min</p>
        </section>
    );
}
