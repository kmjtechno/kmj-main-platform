export interface OnboardingGateStep {
    id: string;
    title: string;
    completed: boolean;
}

export interface OnboardingReadinessGateCardProps {
    tenantName: string;
    steps: OnboardingGateStep[];
    onResumeSetup?: () => void;
    className?: string;
}

export function isOnboardingReady(steps: OnboardingGateStep[]): boolean {
    return steps.length > 0 && steps.every((step) => step.completed);
}

export function OnboardingReadinessGateCard({
    tenantName,
    steps,
    onResumeSetup,
    className = '',
}: OnboardingReadinessGateCardProps) {
    const ready = isOnboardingReady(steps);

    return (
        <section
            aria-label="Onboarding readiness gate"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-sm font-semibold text-slate-900">
                    {tenantName} Onboarding
                </h3>
                {!ready && onResumeSetup ? (
                    <button
                        type="button"
                        onClick={onResumeSetup}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Resume Setup
                    </button>
                ) : null}
            </div>

            {!ready ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"
                >
                    ONBOARDING_PREREQUISITES_PENDING
                </p>
            ) : null}

            <ul className="mt-3 space-y-2">
                {steps.map((step) => (
                    <li
                        key={step.id}
                        className="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                    >
                        <span className="text-slate-800">{step.title}</span>
                        <span
                            className={`rounded px-2 py-0.5 font-medium ${
                                step.completed
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-amber-100 text-amber-800'
                            }`}
                        >
                            {step.completed ? 'ready' : 'pending'}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
