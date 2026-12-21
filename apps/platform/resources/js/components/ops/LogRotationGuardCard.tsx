export interface LogRotationGuardProps {
    hoursSinceRotate: number;
    maxHours: number;
}

export function LogRotationGuardCard({
    hoursSinceRotate,
    maxHours,
}: LogRotationGuardProps) {
    const active = hoursSinceRotate <= maxHours;
    const status = active ? 'LOG_ROTATION_ACTIVE' : 'LOG_ROTATION_STALLED';

    return (
        <section aria-label="Log Rotation Guard">
            <h3>Log Rotation Guard</h3>
            <p>Status: {status}</p>
            <p>Last rotate: {hoursSinceRotate} h ago</p>
            <p>Limit: {maxHours} h</p>
        </section>
    );
}
