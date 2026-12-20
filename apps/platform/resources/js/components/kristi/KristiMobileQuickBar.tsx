import { useEffect, useRef, useState } from 'react';
import {
    isKristiVoiceSupported,
    startKristiVoiceCapture,
} from '@/lib/kristi-mobile-voice';

interface KristiMobileQuickBarProps {
    pendingApprovals: number;
    readOnlyMode: boolean;
    onRefresh: () => void;
    onToggleReadOnly: () => void;
    onVoiceCommand: (transcript: string) => void;
}

export function KristiMobileQuickBar({
    pendingApprovals,
    readOnlyMode,
    onRefresh,
    onToggleReadOnly,
    onVoiceCommand,
}: KristiMobileQuickBarProps) {
    const [voiceSupported, setVoiceSupported] = useState(false);
    const [listening, setListening] = useState(false);
    const stopVoiceRef = useRef<(() => void) | null>(null);

    useEffect(() => {
        setVoiceSupported(isKristiVoiceSupported());
        return () => {
            stopVoiceRef.current?.();
        };
    }, []);

    const handleVoiceToggle = () => {
        if (listening) {
            stopVoiceRef.current?.();
            stopVoiceRef.current = null;
            setListening(false);
            return;
        }

        setListening(true);
        const stop = startKristiVoiceCapture(
            ({ transcript }) => {
                onVoiceCommand(transcript);
            },
            () => {
                setListening(false);
                stopVoiceRef.current = null;
            },
        );

        if (!stop) {
            setListening(false);
            return;
        }
        stopVoiceRef.current = stop;
    };

    return (
        <nav
            aria-label="Kristi Mobile Quick Actions"
            className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-800 bg-slate-950/95 p-3 text-slate-100"
        >
            <div className="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    onClick={onRefresh}
                    className="rounded-md border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800"
                >
                    Refresh Pulse
                </button>

                {voiceSupported ? (
                    <button
                        type="button"
                        onClick={handleVoiceToggle}
                        className={`rounded-md px-3 py-1.5 text-xs font-medium ${
                            listening
                                ? 'bg-rose-600 text-white hover:bg-rose-500'
                                : 'bg-indigo-600 text-white hover:bg-indigo-500'
                        }`}
                    >
                        {listening ? 'Stop Listening' : 'Voice Command'}
                    </button>
                ) : null}

                <button
                    type="button"
                    onClick={onToggleReadOnly}
                    className={`rounded-md border px-3 py-1.5 text-xs font-medium ${
                        readOnlyMode
                            ? 'border-amber-500/40 bg-amber-500/15 text-amber-200'
                            : 'border-slate-700 bg-slate-900 text-slate-200 hover:bg-slate-800'
                    }`}
                >
                    {readOnlyMode ? 'Read-Only Active' : 'Pause Writes'}
                </button>
            </div>

            <span className="rounded-full border border-slate-700 bg-slate-900 px-2.5 py-0.5 text-[11px] text-slate-300">
                {pendingApprovals} Pending
            </span>
        </nav>
    );
}
