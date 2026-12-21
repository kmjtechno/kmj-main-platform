export interface KristiRiskRegisterProps {
    openHighRisks: number;
    mitigatedRisks: number;
}

export function KristiRiskRegisterCard({
    openHighRisks,
    mitigatedRisks,
}: KristiRiskRegisterProps) {
    const clear = openHighRisks === 0;
    const status = clear ? 'RISK_REGISTER_CLEAR' : 'RISK_ITEMS_OPEN';

    return (
        <section aria-label="Kristi Risk Register">
            <h3>Kristi Risk Register</h3>
            <p>Status: {status}</p>
            <p>Open high risks: {openHighRisks}</p>
            <p>Mitigated: {mitigatedRisks}</p>
        </section>
    );
}
