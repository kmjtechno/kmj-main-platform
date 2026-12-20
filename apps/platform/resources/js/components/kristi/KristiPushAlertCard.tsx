import { useState } from 'react';
import {
    detectPushPermission,
    loadAlertPreferences,
    requestPushPermission,
    saveAlertPreferences,
    type KristiAlertCategory,
    type KristiAlertPreferences,
    type KristiPushPermissionState,
} from '@/lib/kristi-push-alerts';

const alertLabels: Array<{
    key: KristiAlertCategory;
    title: string;
    detail: string;
}> = [
    {
        key: 'approval_required',
        title: 'Tier C/D Approvals',
        detail: 'Releases, billing, and high-risk owner gates',
    },
    {
        key: 'ci_failure',
        title: 'CI & Quality Failures',
        detail: 'Failed PR checks or broken build alerts',
    },
    {
        key: 'release_blocker',
        title: 'Release Blockers',
        detail: 'Staging drift, backup, or health warnings',
    },
    {
        key: 'revenue_event',
        title: 'Revenue & Orders',
        detail: 'Confirmed orders and refund audit alerts',
    },
];

export function KristiPushAlertCard() {
    const [permission, setPermission] = useState<KristiPushPermissionState>(
        () => detectPushPermission(),
    );
    const [prefs, setPrefs] = useState<KristiAlertPreferences>(() =>
        loadAlertPreferences(),
    );
    const [busy, setBusy] = useState(false);

    async function handleEnableAlerts() {
        setBusy(true);
        const next = await requestPushPermission();
        setPermission(next);
        setBusy(false);
    }

    function handleToggle(key: KristiAlertCategory) {
        const updated: KristiAlertPreferences = {
            ...prefs,
            [key]: !prefs[key],
        };
        setPrefs(updated);
        saveAlertPreferences(updated);
    }

    return (
        <section
            aria-label="Kristi mobile push alert preferences"
            className="rounded-2xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100 shadow-lg"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-cyan-300 uppercase">
                        Mobile Push Alerts
                    </p>
                    <h2 className="text-base font-semibold text-white">
                        Owner Alert Channels
                    </h2>
                </div>
                {permission === 'granted' ? (
                    <span className="rounded-full border border-emerald-500/40 bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-200 uppercase">
                        Enabled
                    </span>
                ) : permission === 'unsupported' ? (
                    <span className="rounded-full border border-slate-600/40 bg-slate-800 px-2.5 py-0.5 text-[11px] font-semibold text-slate-300 uppercase">
                        Unsupported
                    </span>
                ) : (
                    <button
                        type="button"
                        disabled={busy || permission === 'denied'}
                        onClick={handleEnableAlerts}
                        className="rounded-lg border border-cyan-500/50 bg-cyan-500/15 px-3 py-1.5 text-xs font-semibold text-cyan-200 hover:bg-cyan-500/25 disabled:opacity-50"
                    >
                        {permission === 'denied'
                            ? 'Blocked in Browser'
                            : busy
                              ? 'Requesting...'
                              : 'Enable Push'}
                    </button>
                )}
            </div>

            <div className="mt-3 space-y-2">
                {alertLabels.map((item) => {
                    const enabled = prefs[item.key];
                    return (
                        <button
                            key={item.key}
                            type="button"
                            role="switch"
                            aria-checked={enabled}
                            onClick={() => handleToggle(item.key)}
                            className="flex w-full items-center justify-between gap-3 rounded-xl border border-slate-800 bg-slate-900/60 px-3 py-2.5 text-left hover:border-slate-700"
                        >
                            <div className="min-w-0">
                                <p className="text-xs font-semibold text-white">
                                    {item.title}
                                </p>
                                <p className="text-[11px] text-slate-400">
                                    {item.detail}
                                </p>
                            </div>
                            <span
                                className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase ${
                                    enabled
                                        ? 'bg-cyan-500/20 text-cyan-200'
                                        : 'bg-slate-800 text-slate-400'
                                }`}
                            >
                                {enabled ? 'On' : 'Off'}
                            </span>
                        </button>
                    );
                })}
            </div>
        </section>
    );
}
