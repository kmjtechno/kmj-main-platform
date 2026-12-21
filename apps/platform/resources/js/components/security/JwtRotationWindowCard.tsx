export interface JwtRotationWindowProps {
    activeKeyAgeDays: number;
    maxKeyAgeDays: number;
}

export function JwtRotationWindowCard({
    activeKeyAgeDays,
    maxKeyAgeDays,
}: JwtRotationWindowProps) {
    const healthy = activeKeyAgeDays <= maxKeyAgeDays;
    const status = healthy ? 'ROTATION_WINDOW_HEALTHY' : 'ROTATION_OVERDUE';

    return (
        <section aria-label="JWT Rotation Window">
            <h3>JWT Rotation Window</h3>
            <p>Status: {status}</p>
            <p>Active age: {activeKeyAgeDays} days</p>
            <p>Max age: {maxKeyAgeDays} days</p>
        </section>
    );
}
