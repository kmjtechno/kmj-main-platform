export interface SessionIdleTimeoutGuardProps {
    roleName: string;
    idleTimeoutMinutes: number;
}

export function SessionIdleTimeoutGuardCard({
    roleName,
    idleTimeoutMinutes,
}: SessionIdleTimeoutGuardProps) {
    const enforced = idleTimeoutMinutes > 0 && idleTimeoutMinutes <= 60;
    const statusCode = enforced
        ? 'SESSION_TIMEOUT_ENFORCED'
        : 'SESSION_TIMEOUT_UNSET';

    return (
        <section aria-label="Session idle timeout" data-status={statusCode}>
            <h3>Session Idle Timeout Guard</h3>
            <p>Role: {roleName}</p>
            <p>Timeout: {idleTimeoutMinutes}m</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
