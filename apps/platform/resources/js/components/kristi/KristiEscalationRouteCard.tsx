export interface KristiEscalationRouteProps {
    primaryOnCall: string;
    backupOnCall: string;
}

export function KristiEscalationRouteCard({
    primaryOnCall,
    backupOnCall,
}: KristiEscalationRouteProps) {
    const ready = primaryOnCall.length > 0 && backupOnCall.length > 0;
    const status = ready ? 'ESCALATION_READY' : 'ESCALATION_UNASSIGNED';

    return (
        <section aria-label="Kristi Escalation Route">
            <h3>Kristi Escalation Route</h3>
            <p>Status: {status}</p>
            <p>Primary: {primaryOnCall}</p>
            <p>Backup: {backupOnCall}</p>
        </section>
    );
}
