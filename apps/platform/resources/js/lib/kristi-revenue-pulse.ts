export type KristiGatewayMode = 'unconfigured' | 'sandbox' | 'live';

export interface KristiGatewayReadiness {
    provider: 'razorpay' | 'cashfree';
    mode: KristiGatewayMode;
    webhookVerified: boolean;
    sandboxProbePassed: boolean;
}

export interface KristiRevenueSnapshot {
    recordedInrPaise: number;
    refundedInrPaise: number;
    pendingFulfillmentCount: number;
    activePaidPlansCount: number;
    gateways: readonly KristiGatewayReadiness[];
}

export function calculateNetRevenueInr(
    snapshot: KristiRevenueSnapshot,
): number {
    const netPaise = Math.max(
        0,
        snapshot.recordedInrPaise - snapshot.refundedInrPaise,
    );

    return Math.round(netPaise / 100);
}

export function formatInrAmount(amountInr: number): string {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        maximumFractionDigits: 0,
    }).format(amountInr);
}

export function listRevenueBlockers(
    snapshot: KristiRevenueSnapshot,
): string[] {
    const blockers: string[] = [];

    const hasLiveGateway = snapshot.gateways.some(
        (gateway) => gateway.mode === 'live' && gateway.webhookVerified,
    );
    if (!hasLiveGateway) {
        blockers.push('No live payment gateway with verified webhook active.');
    }

    if (snapshot.activePaidPlansCount === 0) {
        blockers.push('No active paid plans published for customer checkout.');
    }

    if (snapshot.pendingFulfillmentCount > 0) {
        blockers.push(
            `${snapshot.pendingFulfillmentCount} confirmed order(s) awaiting fulfillment.`,
        );
    }

    return blockers;
}
