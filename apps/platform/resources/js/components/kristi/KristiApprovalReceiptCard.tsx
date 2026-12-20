import { useState } from 'react';
import {
    formatApprovalReceiptLine,
    type KristiApprovalReceipt,
} from '@/lib/kristi-approval-receipt';

type KristiApprovalReceiptCardProps = {
    receipt: KristiApprovalReceipt;
};

export function KristiApprovalReceiptCard({
    receipt,
}: KristiApprovalReceiptCardProps) {
    const [copied, setCopied] = useState(false);

    async function handleCopy() {
        if (typeof navigator === 'undefined' || !navigator.clipboard) {
            return;
        }
        try {
            await navigator.clipboard.writeText(
                formatApprovalReceiptLine(receipt),
            );
            setCopied(true);
        } catch {
            setCopied(false);
        }
    }

    return (
        <article
            aria-label="Kristi signed approval receipt"
            className="rounded-2xl border border-slate-800 bg-slate-950/90 p-3.5 text-slate-100 shadow-lg"
        >
            <div className="flex items-center justify-between gap-2">
                <span className="rounded-full border border-cyan-500/40 bg-cyan-500/15 px-2 py-0.5 text-[10px] font-semibold text-cyan-200 uppercase">
                    Tier {receipt.tier} · {receipt.decision}
                </span>
                <button
                    type="button"
                    onClick={() => void handleCopy()}
                    className="rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1 text-[11px] font-medium text-slate-200 hover:border-cyan-400"
                >
                    {copied ? 'Copied' : 'Copy Receipt'}
                </button>
            </div>
            <p className="mt-2 font-mono text-xs text-white">
                {receipt.capability}
            </p>
            <p className="mt-1 font-mono text-[11px] text-slate-400">
                ID: {receipt.receiptId} · Ref: {receipt.targetRef}
            </p>
            <p className="mt-0.5 text-[11px] text-slate-400">
                Actor: {receipt.actor} · {receipt.recordedAtIso}
            </p>
        </article>
    );
}
