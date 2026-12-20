export interface TlsCertExpiryGuardProps {
    domainName: string;
    daysRemaining: number;
    autoRenewEnabled: boolean;
}

export function TlsCertExpiryGuardCard({
    domainName,
    daysRemaining,
    autoRenewEnabled,
}: TlsCertExpiryGuardProps) {
    const healthy = daysRemaining >= 21 && autoRenewEnabled;
    const statusCode = healthy ? 'TLS_CERT_HEALTHY' : 'TLS_CERT_EXPIRING_SOON';

    return (
        <section aria-label="TLS certificate guard" data-status={statusCode}>
            <h3>TLS Certificate Expiry Guard</h3>
            <p>Domain: {domainName}</p>
            <p>Days Remaining: {daysRemaining}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
