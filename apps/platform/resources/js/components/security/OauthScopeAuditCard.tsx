export interface OauthScopeAuditProps {
    grantedScopes: number;
    approvedScopes: number;
}

export function OauthScopeAuditCard({
    grantedScopes,
    approvedScopes,
}: OauthScopeAuditProps) {
    const compliant = grantedScopes <= approvedScopes;
    const status = compliant ? 'OAUTH_SCOPES_MINIMAL' : 'OAUTH_SCOPES_EXCESS';

    return (
        <section aria-label="OAuth Scope Audit">
            <h3>OAuth Scope Audit</h3>
            <p>Status: {status}</p>
            <p>Granted: {grantedScopes}</p>
            <p>Approved: {approvedScopes}</p>
        </section>
    );
}
