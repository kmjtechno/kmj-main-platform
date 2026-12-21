export interface KristiDailyPulseProps {
    activeAgents: number;
    greenPrCount: number;
    openAlerts: number;
}

export function KristiDailyPulseCard({
    activeAgents,
    greenPrCount,
    openAlerts,
}: KristiDailyPulseProps) {
    const statusCode =
        openAlerts === 0 ? 'DAILY_PULSE_NOMINAL' : 'DAILY_PULSE_ATTENTION';

    return (
        <section aria-label="Kristi daily pulse" data-status={statusCode}>
            <h3>Kristi Daily Pulse</h3>
            <p>Active Agents: {activeAgents}</p>
            <p>Green PRs: {greenPrCount}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
