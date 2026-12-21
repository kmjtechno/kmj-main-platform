export interface RedisCacheEvictionGuardProps {
    evictionsPerMin: number;
    maxEvictionsPerMin: number;
}

export function RedisCacheEvictionGuardCard({
    evictionsPerMin,
    maxEvictionsPerMin,
}: RedisCacheEvictionGuardProps) {
    const withinLimit = evictionsPerMin <= maxEvictionsPerMin;
    const status = withinLimit
        ? 'CACHE_EVICTION_NOMINAL'
        : 'CACHE_EVICTION_SPIKE';

    return (
        <section aria-label="Redis Cache Eviction Guard">
            <h3>Redis Cache Eviction Guard</h3>
            <p>Status: {status}</p>
            <p>Evictions/min: {evictionsPerMin}</p>
            <p>Limit/min: {maxEvictionsPerMin}</p>
        </section>
    );
}
