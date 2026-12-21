export interface InodeUsageGuardProps {
    readonly mountLabel: string;
    readonly usedPercent: number;
    readonly maxPercent: number;
}

export function InodeUsageGuardCard(props: InodeUsageGuardProps) {
    const status =
        props.usedPercent <= props.maxPercent
            ? 'INODE_USAGE_OK'
            : 'INODE_PRESSURE_HIGH';

    return (
        <section
            aria-label="Inode usage guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Inode Usage Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.mountLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Inodes: {props.usedPercent}%
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
