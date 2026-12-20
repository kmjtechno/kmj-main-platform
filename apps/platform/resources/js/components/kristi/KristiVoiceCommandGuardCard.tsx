export type VoiceActionRisk = 'read-only' | 'elevated' | 'critical';

export interface KristiVoiceCommandRequest {
    commandLabel: string;
    risk: VoiceActionRisk;
    confirmed: boolean;
}

export interface KristiVoiceCommandGuardCardProps {
    request: KristiVoiceCommandRequest;
    onConfirmAction?: () => void;
    className?: string;
}

export function requiresVoiceConfirmation(
    request: KristiVoiceCommandRequest,
): boolean {
    return request.risk !== 'read-only' && !request.confirmed;
}

function riskTone(risk: VoiceActionRisk): string {
    if (risk === 'read-only') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (risk === 'elevated') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function KristiVoiceCommandGuardCard({
    request,
    onConfirmAction,
    className = '',
}: KristiVoiceCommandGuardCardProps) {
    const needsConfirm = requiresVoiceConfirmation(request);

    return (
        <section
            aria-label="Kristi voice command guard"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Voice Command Guard
                    </h3>
                    <p className="text-xs text-slate-500">
                        {request.commandLabel}
                    </p>
                </div>
                {needsConfirm && onConfirmAction ? (
                    <button
                        type="button"
                        onClick={onConfirmAction}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Confirm Action
                    </button>
                ) : null}
            </div>

            {needsConfirm ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"
                >
                    VOICE_ACTION_CONFIRMATION_REQUIRED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    {request.confirmed ? 'Confirmed' : 'Pending review'}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${riskTone(request.risk)}`}
                >
                    {request.risk}
                </span>
            </div>
        </section>
    );
}
