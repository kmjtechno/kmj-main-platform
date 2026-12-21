export type PolicyEnforcement = 'owner-confirm' | 'auto-deny' | 'allow';

export interface KristiApprovalPolicyRule {
    id: string;
    capability: string;
    riskTier: 'low' | 'medium' | 'high';
    enforcement: PolicyEnforcement;
}

export interface KristiApprovalPolicyMatrixProps {
    rules: KristiApprovalPolicyRule[];
    className?: string;
}

export function hasUnprotectedPolicyRule(
    rules: KristiApprovalPolicyRule[],
): boolean {
    return rules.some(
        (rule) => rule.riskTier === 'high' && rule.enforcement === 'allow',
    );
}

function enforcementTone(enforcement: PolicyEnforcement): string {
    if (enforcement === 'auto-deny') {
        return 'bg-rose-100 text-rose-800 border-rose-200';
    }
    if (enforcement === 'owner-confirm') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-emerald-100 text-emerald-800 border-emerald-200';
}

export function KristiApprovalPolicyMatrix({
    rules,
    className = '',
}: KristiApprovalPolicyMatrixProps) {
    const unprotected = hasUnprotectedPolicyRule(rules);

    return (
        <section
            aria-label="Kristi approval policy matrix"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Kristi Approval Policy Matrix
            </h3>

            {unprotected ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    UNPROTECTED_POLICY_RULE_DETECTED
                </p>
            ) : null}

            <ul className="mt-3 space-y-2">
                {rules.map((rule) => (
                    <li
                        key={rule.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                    >
                        <div>
                            <p className="font-medium text-slate-900">
                                {rule.capability}
                            </p>
                            <p className="text-slate-500">
                                Risk: {rule.riskTier}
                            </p>
                        </div>
                        <span
                            className={`rounded border px-2 py-0.5 font-medium ${enforcementTone(rule.enforcement)}`}
                        >
                            {rule.enforcement}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
