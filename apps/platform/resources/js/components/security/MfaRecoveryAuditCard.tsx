export interface MfaRecoveryAuditProps {
    enrolledAdmins: number;
    totalAdmins: number;
}

export function MfaRecoveryAuditCard({
    enrolledAdmins,
    totalAdmins,
}: MfaRecoveryAuditProps) {
    const ready = enrolledAdmins === totalAdmins && totalAdmins > 0;
    const status = ready ? 'MFA_RECOVERY_READY' : 'MFA_RECOVERY_INCOMPLETE';

    return (
        <section aria-label="MFA Recovery Audit">
            <h3>MFA Recovery Audit</h3>
            <p>Status: {status}</p>
            <p>Enrolled: {enrolledAdmins}</p>
            <p>Total admins: {totalAdmins}</p>
        </section>
    );
}
