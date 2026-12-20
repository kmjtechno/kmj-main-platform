import { useEffect, useState } from 'react';
import {
    detectPasskeyCapability,
    requiresStrictPasskey,
    type KristiPasskeyCapability,
    type KristiTierApprovalAction,
} from '@/lib/kristi-passkey-gate';

type KristiPasskeyConfirmSheetProps = {
    action: KristiTierApprovalAction;
    submitting?: boolean;
    onConfirm: (actionId: string) => void;
    onCancel: () => void;
};

export function KristiPasskeyConfirmSheet({
    action,
    submitting = false,
    onConfirm,
    onCancel,
}: KristiPasskeyConfirmSheetProps) {
    const [capability, setCapability] = useState<KristiPasskeyCapability>({
        supported: false,
        platformAuthenticator: false,
    });
    const [checked, setChecked] = useState(false);

    useEffect(() => {
        let active = true;
        void detectPasskeyCapability().then((result) => {
            if (active) {
                setCapability(result);
                setChecked(true);
            }
        });
        return () => {
            active = false;
        };
    }, []);

    const strictGate = requiresStrictPasskey(action);
    const canProceed = checked && capability.supported && !submitting;

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-label={`Confirm Tier ${action.tier} action`}
            className="rounded-2xl border border-amber-500/40 bg-slate-950 p-4 text-slate-100 shadow-2xl"
        >
            <div className="flex items-center justify-between gap-2">
                <span className="rounded-full border border-amber-500/40 bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-amber-200 uppercase">
                    Tier {action.tier} Owner Gate
                </span>
                <span className="font-mono text-[11px] text-slate-400">
                    {action.targetRef}
                </span>
            </div>

            <h3 className="mt-2 text-base font-semibold text-white">
                {action.title}
            </h3>
            <p className="mt-1 text-xs text-slate-300">{action.summary}</p>

            <div className="mt-3 rounded-xl border border-slate-800 bg-slate-900/70 p-3 text-xs text-slate-300">
                {!checked ? (
                    <p>Checking device passkey support...</p>
                ) : !capability.supported ? (
                    <p className="text-rose-300">
                        WebAuthn passkey is unavailable on this browser. High-
                        risk Tier {action.tier} approval stays fail-closed.
                    </p>
                ) : (
                    <p className="text-emerald-300">
                        {capability.platformAuthenticator
                            ? 'Device biometric/passkey authenticator ready.'
                            : 'External security key (WebAuthn) ready.'}{' '}
                        Server-side verification is enforced on submit.
                    </p>
                )}
            </div>

            <div className="mt-4 flex items-center justify-end gap-2">
                <button
                    type="button"
                    onClick={onCancel}
                    className="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-medium text-slate-200 hover:border-slate-500"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    disabled={strictGate ? !canProceed : submitting}
                    onClick={() => onConfirm(action.id)}
                    className="rounded-lg bg-amber-400 px-3.5 py-1.5 text-xs font-semibold text-slate-950 hover:bg-amber-300 disabled:opacity-50"
                >
                    {submitting
                        ? 'Verifying...'
                        : 'Verify with Passkey & Approve'}
                </button>
            </div>
        </div>
    );
}
