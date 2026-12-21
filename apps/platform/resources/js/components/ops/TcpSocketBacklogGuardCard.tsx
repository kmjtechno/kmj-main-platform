export interface TcpSocketBacklogGuardProps {
    readonly nodeLabel: string;
    readonly queuedSockets: number;
    readonly maxQueue: number;
}

export function TcpSocketBacklogGuardCard(props: TcpSocketBacklogGuardProps) {
    const status =
        props.queuedSockets <= props.maxQueue
            ? 'BACKLOG_NOMINAL'
            : 'BACKLOG_SATURATED';

    return (
        <section
            aria-label="TCP socket backlog guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                TCP Socket Backlog Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.nodeLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Queued: {props.queuedSockets}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
