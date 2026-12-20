type TransportStatus = 'ready' | 'disabled';

export type MailTransportReasonCode =
    | 'STAGE_ISOLATION_ACTIVE'
    | 'TRANSPORT_DISABLED_BY_POLICY'
    | 'MISSING_TRANSPORT_CONFIGURATION'
    | 'DOMAIN_AUTHENTICATION_PENDING'
    | 'TRANSPORT_READY';

export interface MailTransportSetupWorkflow {
    visible: boolean;
    ownerOnly: boolean;
    steps: string[];
}

export interface MailTransportReasonPayload {
    status: TransportStatus;
    reasonCode: MailTransportReasonCode;
    safeMessage: string;
    ownerActionRequired: boolean;
    stageIsolationPreserved: boolean;
    setupWorkflow: MailTransportSetupWorkflow;
}

export interface MailTransportDisabledBannerProps {
    payload: MailTransportReasonPayload;
    onOpenOwnerSetup?: () => void;
}

export function MailTransportDisabledBanner({
    payload,
    onOpenOwnerSetup,
}: MailTransportDisabledBannerProps) {
    if (payload.status === 'ready') {
        return null;
    }

    const showSteps =
        payload.setupWorkflow.visible && payload.setupWorkflow.steps.length > 0;

    return (
        <aside
            aria-label="Mail Transport Status Notice"
            className="space-y-4 rounded-2xl border border-amber-500/30 bg-amber-950/20 p-5 text-slate-100"
            role="status"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-amber-300 uppercase">
                        {payload.reasonCode}
                    </p>
                    <p className="mt-1 text-sm text-slate-200">
                        {payload.safeMessage}
                    </p>
                </div>
                {payload.stageIsolationPreserved && (
                    <span className="rounded-full border border-sky-400/40 bg-sky-500/10 px-3 py-1 text-xs font-medium text-sky-200">
                        Stage Isolation Active
                    </span>
                )}
            </div>

            {showSteps && (
                <div
                    aria-label="Owner Mail Setup Workflow"
                    className="space-y-3 rounded-xl border border-slate-800 bg-slate-950/70 p-4"
                >
                    <h3 className="text-xs font-semibold tracking-wide text-slate-300 uppercase">
                        Owner-Only Setup Checklist
                    </h3>
                    <ol className="list-decimal space-y-1.5 pl-5 text-xs text-slate-300">
                        {payload.setupWorkflow.steps.map((step) => (
                            <li key={step}>{step}</li>
                        ))}
                    </ol>
                    {onOpenOwnerSetup && (
                        <button
                            className="min-h-11 rounded-xl border border-amber-400/50 bg-amber-500/15 px-4 py-2 text-sm font-medium text-amber-100 transition hover:bg-amber-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400"
                            onClick={onOpenOwnerSetup}
                            type="button"
                        >
                            Open Owner Mail Settings
                        </button>
                    )}
                </div>
            )}
        </aside>
    );
}
