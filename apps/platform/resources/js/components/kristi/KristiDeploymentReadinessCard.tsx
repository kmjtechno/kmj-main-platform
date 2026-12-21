export interface KristiDeploymentReadinessProps {
    environmentName: string;
    passedGates: number;
    requiredGates: number;
}

export function KristiDeploymentReadinessCard({
    environmentName,
    passedGates,
    requiredGates,
}: KristiDeploymentReadinessProps) {
    const ready = requiredGates > 0 && passedGates >= requiredGates;
    const statusCode = ready ? 'DEPLOY_GATE_READY' : 'DEPLOY_GATE_BLOCKED';

    return (
        <section aria-label="Kristi deploy gate" data-status={statusCode}>
            <h3>Kristi Deployment Readiness</h3>
            <p>Environment: {environmentName}</p>
            <p>Gates Passed: {passedGates}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
