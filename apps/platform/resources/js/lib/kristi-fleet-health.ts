export type FleetProjectHealthState =
    | 'ready'
    | 'degraded'
    | 'offline'
    | 'unknown';

export type FleetProjectRow = {
    project: string;
    device: string;
    state: FleetProjectHealthState;
    queued: number;
    running: number;
    waiting: number;
    availableSlots: number;
};

export type ReleasePointerSnapshot = {
    environment: 'staging' | 'production';
    releaseId: string | null;
    healthy: boolean | null;
    behindMainCount: number | null;
};

export type KristiFleetHealthSnapshot = {
    projects: FleetProjectRow[];
    releases: ReleasePointerSnapshot[];
    updatedAt: string | null;
};

export function summarizeFleetHealth(snapshot: KristiFleetHealthSnapshot): {
    readyCount: number;
    totalProjects: number;
    totalQueued: number;
    totalSlots: number;
    attentionCount: number;
} {
    let readyCount = 0;
    let totalQueued = 0;
    let totalSlots = 0;
    let attentionCount = 0;

    for (const row of snapshot.projects) {
        if (row.state === 'ready') {
            readyCount += 1;
        } else {
            attentionCount += 1;
        }
        totalQueued += Math.max(0, row.queued);
        totalSlots += Math.max(0, row.availableSlots);
    }

    return {
        readyCount,
        totalProjects: snapshot.projects.length,
        totalQueued,
        totalSlots,
        attentionCount,
    };
}

export function formatReleaseLabel(release: ReleasePointerSnapshot): string {
    if (!release.releaseId) {
        return 'Unverified';
    }
    if (release.behindMainCount === null || release.behindMainCount <= 0) {
        return release.releaseId;
    }
    return `${release.releaseId} (${release.behindMainCount} behind main)`;
}
