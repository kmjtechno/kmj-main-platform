export interface ApiRateLimitPolicyProps {
    policyName: string;
    requestsPerMinute: number;
    throttledCount: number;
}

export function ApiRateLimitPolicyCard({
    policyName,
    requestsPerMinute,
    throttledCount,
}: ApiRateLimitPolicyProps) {
    const statusCode =
        throttledCount > 0 ? 'RATE_LIMIT_THROTTLED' : 'RATE_LIMIT_NORMAL';

    return (
        <section aria-label="API rate limit policy" data-status={statusCode}>
            <h3>API Rate Limit Policy</h3>
            <p>Policy: {policyName}</p>
            <p>Limit: {requestsPerMinute} rpm</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
