import { useEffect, useState } from 'react';
import {
    getKristiNotificationStatus,
    isKristiStandaloneMode,
    registerKristiServiceWorker,
    requestKristiNotificationPermission,
    type KristiInstallPromptEvent,
    type KristiNotificationStatus,
} from '@/lib/kristi-pwa';

export function KristiMobileInstallBanner() {
    const [standalone, setStandalone] = useState(false);
    const [swReady, setSwReady] = useState(false);
    const [installPrompt, setInstallPrompt] =
        useState<KristiInstallPromptEvent | null>(null);
    const [notifStatus, setNotifStatus] =
        useState<KristiNotificationStatus>('default');

    useEffect(() => {
        setStandalone(isKristiStandaloneMode());
        setNotifStatus(getKristiNotificationStatus());

        void registerKristiServiceWorker().then((reg) => {
            if (reg) {
                setSwReady(true);
            }
        });

        const handleBeforeInstall = (event: Event) => {
            event.preventDefault();
            setInstallPrompt(event as KristiInstallPromptEvent);
        };

        window.addEventListener('beforeinstallprompt', handleBeforeInstall);
        return () => {
            window.removeEventListener(
                'beforeinstallprompt',
                handleBeforeInstall,
            );
        };
    }, []);

    const handleInstall = async () => {
        if (!installPrompt) {
            return;
        }
        await installPrompt.prompt();
        const choice = await installPrompt.userChoice;
        if (choice.outcome === 'accepted') {
            setStandalone(true);
        }
        setInstallPrompt(null);
    };

    const handleEnableAlerts = async () => {
        const result = await requestKristiNotificationPermission();
        setNotifStatus(result);
    };

    return (
        <section
            aria-label="Kristi Mobile App Setup"
            className="rounded-xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="text-sm font-semibold tracking-tight">
                        Kristi Mobile App
                    </h2>
                    <p className="text-xs text-slate-400">
                        Install on phone for fast owner approvals and alerts
                    </p>
                </div>
                <span className="rounded-full border border-emerald-500/40 bg-emerald-500/10 px-2.5 py-0.5 text-[11px] font-medium text-emerald-200">
                    {standalone
                        ? 'Installed'
                        : swReady
                          ? 'PWA Ready'
                          : 'Web Mode'}
                </span>
            </div>

            <div className="mt-3 flex flex-wrap items-center gap-2">
                {installPrompt && !standalone ? (
                    <button
                        type="button"
                        onClick={() => {
                            void handleInstall();
                        }}
                        className="rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-500"
                    >
                        Install on Phone
                    </button>
                ) : null}

                {notifStatus === 'default' ? (
                    <button
                        type="button"
                        onClick={() => {
                            void handleEnableAlerts();
                        }}
                        className="rounded-md border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800"
                    >
                        Enable Push Alerts
                    </button>
                ) : (
                    <span className="text-[11px] text-slate-400">
                        Alerts: {notifStatus}
                    </span>
                )}
            </div>
        </section>
    );
}
