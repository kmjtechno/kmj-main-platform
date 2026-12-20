type DevicePlatform = 'linux' | 'windows';

export interface FleetDeviceGrantRow {
    deviceId: string;
    projectSlug: string;
    platform: DevicePlatform;
    availableSlots: number;
    writeGranted: boolean;
}

export interface FleetDeviceGrantMatrixProps {
    devices: FleetDeviceGrantRow[];
    onInspectDevice?: (deviceId: string) => void;
}

export function sumAvailableFleetSlots(devices: FleetDeviceGrantRow[]): number {
    return devices.reduce((total, item) => total + item.availableSlots, 0);
}

export function FleetDeviceGrantMatrix({
    devices,
    onInspectDevice,
}: FleetDeviceGrantMatrixProps) {
    const totalSlots = sumAvailableFleetSlots(devices);

    return (
        <section
            aria-label="Fleet Device Grant Matrix"
            className="space-y-5 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-sky-400 uppercase">
                        CodeBridge Fleet Governance
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        Enrolled Device Grants
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    Slots Ready: {totalSlots}
                </span>
            </header>

            <ul className="space-y-3">
                {devices.map((device) => (
                    <li
                        className="rounded-xl border border-slate-800 bg-slate-900/70 p-4"
                        key={device.deviceId}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p className="text-sm font-semibold text-white">
                                    {device.projectSlug}
                                </p>
                                <p className="text-xs text-slate-400">
                                    {device.platform} · Slots:{' '}
                                    {device.availableSlots}
                                </p>
                            </div>
                            <span className="rounded-full border border-slate-700 px-2.5 py-0.5 text-xs text-slate-200 uppercase">
                                {device.writeGranted
                                    ? 'WRITE_GRANTED'
                                    : 'READ_ONLY'}
                            </span>
                        </div>

                        {onInspectDevice && (
                            <button
                                className="mt-3 min-h-11 rounded-xl border border-sky-400/50 bg-sky-500/15 px-4 py-2 text-xs font-medium text-sky-100 transition hover:bg-sky-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-400"
                                onClick={() => onInspectDevice(device.deviceId)}
                                type="button"
                            >
                                Inspect Device Grant
                            </button>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
