export type KristiApprovalReceipt = {
    receiptId: string;
    capability: string;
    tier: 'A' | 'B' | 'C' | 'D';
    decision: 'approved' | 'denied';
    actor: string;
    targetRef: string;
    recordedAtIso: string;
};

export function formatApprovalReceiptLine(
    receipt: KristiApprovalReceipt,
): string {
    return [
        `receipt=${receipt.receiptId}`,
        `cap=${receipt.capability}`,
        `tier=${receipt.tier}`,
        `decision=${receipt.decision}`,
        `ref=${receipt.targetRef}`,
        `at=${receipt.recordedAtIso}`,
    ].join(' | ');
}
