export interface OwnerMfaEnrollmentProps {
    ownerEmail: string;
    totpEnabled: boolean;
    hardwareTokenCount: number;
}

export function OwnerMfaEnrollmentGuard({
    ownerEmail,
    totpEnabled,
    hardwareTokenCount,
}: OwnerMfaEnrollmentProps) {
    const enrolled = totpEnabled && hardwareTokenCount > 0;
    const statusCode = enrolled ? 'OWNER_MFA_VERIFIED' : 'OWNER_MFA_REQUIRED';

    return (
        <section aria-label="Owner MFA guard" data-status={statusCode}>
            <h3>Owner MFA Enrollment Guard</h3>
            <p>Owner: {ownerEmail}</p>
            <p>Hardware Tokens: {hardwareTokenCount}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
