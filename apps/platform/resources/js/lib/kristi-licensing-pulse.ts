export type LicensingProductSummary = {
    slug: string;
    name: string;
    activeLicenses: number;
    activeDevices: number;
    expiringSoon: number;
    signerReady: boolean;
};

export type KristiLicensingSnapshot = {
    products: LicensingProductSummary[];
    pendingRevocations: number;
    updatedAt: string | null;
};

export function summarizeLicensingPulse(snapshot: KristiLicensingSnapshot): {
    totalLicenses: number;
    totalDevices: number;
    totalExpiringSoon: number;
    readySigners: number;
} {
    let totalLicenses = 0;
    let totalDevices = 0;
    let totalExpiringSoon = 0;
    let readySigners = 0;

    for (const product of snapshot.products) {
        totalLicenses += Math.max(0, product.activeLicenses);
        totalDevices += Math.max(0, product.activeDevices);
        totalExpiringSoon += Math.max(0, product.expiringSoon);
        if (product.signerReady) {
            readySigners += 1;
        }
    }

    return {
        totalLicenses,
        totalDevices,
        totalExpiringSoon,
        readySigners,
    };
}
