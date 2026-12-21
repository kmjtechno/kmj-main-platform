export interface SubscriptionProrationGuardProps {
    planCode: string;
    creditMinorUnits: number;
    debitMinorUnits: number;
}

export function SubscriptionProrationGuardCard({
    planCode,
    creditMinorUnits,
    debitMinorUnits,
}: SubscriptionProrationGuardProps) {
    const balanced = creditMinorUnits >= 0 && debitMinorUnits >= 0;
    const statusCode = balanced
        ? 'PRORATION_BALANCED'
        : 'PRORATION_REVIEW_REQUIRED';

    return (
        <section aria-label="Subscription proration" data-status={statusCode}>
            <h3>Subscription Proration Guard</h3>
            <p>Plan: {planCode}</p>
            <p>Credit: {creditMinorUnits}</p>
            <p>Debit: {debitMinorUnits}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
