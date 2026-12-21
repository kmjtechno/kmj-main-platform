export interface QueueThroughputGuardProps {
    jobsPerMinute: number;
    minJobsPerMinute: number;
}

export function QueueThroughputGuardCard({
    jobsPerMinute,
    minJobsPerMinute,
}: QueueThroughputGuardProps) {
    const healthy = jobsPerMinute >= minJobsPerMinute;
    const status = healthy ? 'THROUGHPUT_HEALTHY' : 'THROUGHPUT_DEGRADED';

    return (
        <section aria-label="Queue Throughput Guard">
            <h3>Queue Throughput Guard</h3>
            <p>Status: {status}</p>
            <p>Rate/min: {jobsPerMinute}</p>
            <p>Floor/min: {minJobsPerMinute}</p>
        </section>
    );
}
