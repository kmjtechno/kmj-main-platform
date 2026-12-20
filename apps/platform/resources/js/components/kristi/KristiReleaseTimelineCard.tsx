export interface KristiReleaseTimelineProps {
    milestone: string;
    slippageHours: number;
}

export function KristiReleaseTimelineCard({
    milestone,
    slippageHours,
}: KristiReleaseTimelineProps) {
    const onSchedule = slippageHours <= 0;
    const status = onSchedule ? 'TIMELINE_ON_SCHEDULE' : 'TIMELINE_DELAYED';

    return (
        <section aria-label="Kristi Release Timeline">
            <h3>Kristi Release Timeline</h3>
            <p>Status: {status}</p>
            <p>Milestone: {milestone}</p>
            <p>Slippage: {slippageHours} h</p>
        </section>
    );
}
