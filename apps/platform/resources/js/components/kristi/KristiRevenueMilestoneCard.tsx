export interface KristiRevenueMilestoneProps {
    milestoneName: string;
    completedPercent: number;
    targetPercent: number;
}

export function KristiRevenueMilestoneCard({
    milestoneName,
    completedPercent,
    targetPercent,
}: KristiRevenueMilestoneProps) {
    const onTrack = completedPercent >= targetPercent;
    const statusCode = onTrack ? 'MILESTONE_ON_TRACK' : 'MILESTONE_BEHIND';

    return (
        <section aria-label="Kristi revenue milestone" data-status={statusCode}>
            <h3>Kristi Revenue Milestone</h3>
            <p>Milestone: {milestoneName}</p>
            <p>Progress: {completedPercent}%</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
