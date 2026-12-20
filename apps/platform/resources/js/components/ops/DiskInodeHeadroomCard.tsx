export interface DiskInodeHeadroomProps {
    freeInodePercent: number;
    minFreePercent: number;
}

export function DiskInodeHeadroomCard({
    freeInodePercent,
    minFreePercent,
}: DiskInodeHeadroomProps) {
    const ok = freeInodePercent >= minFreePercent;
    const status = ok ? 'INODE_HEADROOM_OK' : 'INODE_EXHAUSTION_RISK';

    return (
        <section aria-label="Disk Inode Headroom">
            <h3>Disk Inode Headroom</h3>
            <p>Status: {status}</p>
            <p>Free inodes: {freeInodePercent}%</p>
            <p>Floor: {minFreePercent}%</p>
        </section>
    );
}
