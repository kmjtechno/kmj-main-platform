export interface WorkerMemoryCeilingProps {
    usedMb: number;
    ceilingMb: number;
}

export function WorkerMemoryCeilingCard({
    usedMb,
    ceilingMb,
}: WorkerMemoryCeilingProps) {
    const within = usedMb <= ceilingMb;
    const status = within ? 'MEMORY_WITHIN_CEILING' : 'MEMORY_PRESSURE';

    return (
        <section aria-label="Worker Memory Ceiling">
            <h3>Worker Memory Ceiling</h3>
            <p>Status: {status}</p>
            <p>Used: {usedMb} MB</p>
            <p>Ceiling: {ceilingMb} MB</p>
        </section>
    );
}
