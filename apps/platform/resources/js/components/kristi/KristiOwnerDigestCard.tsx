export interface KristiOwnerDigestProps {
    delivered: boolean;
    pendingItems: number;
}

export function KristiOwnerDigestCard({
    delivered,
    pendingItems,
}: KristiOwnerDigestProps) {
    const status = delivered ? 'DIGEST_DELIVERED' : 'DIGEST_DELAYED';

    return (
        <section aria-label="Kristi Owner Digest">
            <h3>Kristi Owner Digest</h3>
            <p>Status: {status}</p>
            <p>Pending items: {pendingItems}</p>
        </section>
    );
}
