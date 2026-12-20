export interface ApiClientScopeGuardProps {
    assignedScopes: number;
    maxAllowedScopes: number;
}

export function ApiClientScopeGuardCard({
    assignedScopes,
    maxAllowedScopes,
}: ApiClientScopeGuardProps) {
    const bounded = assignedScopes <= maxAllowedScopes;
    const status = bounded ? 'CLIENT_SCOPE_BOUNDED' : 'CLIENT_SCOPE_OVERBROAD';

    return (
        <section aria-label="API Client Scope Guard">
            <h3>API Client Scope Guard</h3>
            <p>Status: {status}</p>
            <p>Assigned: {assignedScopes}</p>
            <p>Limit: {maxAllowedScopes}</p>
        </section>
    );
}
