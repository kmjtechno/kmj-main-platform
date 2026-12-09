<?php

namespace KMJ\MainPlatform\Entitlements\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use KMJ\MainPlatform\Entitlements\Contracts\DomainEventRecorder;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;
use KMJ\MainPlatform\Entitlements\Models\EntitlementLedgerEntry;
use KMJ\MainPlatform\Entitlements\Models\EntitlementPolicy;

final class EntitlementIssuer
{
    public function __construct(private readonly DomainEventRecorder $events) {}

    public function issue(
        string $organizationId,
        EntitlementPolicy $policy,
        string $idempotencyKey,
        ?DateTimeInterface $endsAt = null,
    ): Entitlement {
        return $this->persist($organizationId, $policy, $idempotencyKey, $endsAt);
    }

    /**
     * Persist an explicitly authorized, finite term. The caller must verify
     * payment/order evidence and acquire the relevant business locks first.
     * This primitive never authorizes a payment or a signed native license.
     */
    public function issueForTerm(
        string $organizationId,
        EntitlementPolicy $policy,
        string $idempotencyKey,
        DateTimeInterface $startsAt,
        DateTimeInterface $endsAt,
    ): Entitlement {
        if ($startsAt->getTimestamp() >= $endsAt->getTimestamp()) {
            throw new InvalidArgumentException('Entitlement term must have a positive duration.');
        }

        $utc = new DateTimeZone('UTC');

        return $this->persist(
            $organizationId,
            $policy,
            $idempotencyKey,
            DateTimeImmutable::createFromInterface($endsAt)->setTimezone($utc),
            DateTimeImmutable::createFromInterface($startsAt)->setTimezone($utc),
        );
    }

    private function persist(
        string $organizationId,
        EntitlementPolicy $policy,
        string $idempotencyKey,
        ?DateTimeInterface $endsAt,
        ?DateTimeInterface $startsAt = null,
    ): Entitlement {
        $idempotencyKey = trim($idempotencyKey);

        if ($organizationId === '' || $idempotencyKey === '') {
            throw new InvalidArgumentException('Organization and idempotency key are required.');
        }

        if ($policy->status !== 'active') {
            throw new DomainException('Only an active entitlement policy can issue an entitlement.');
        }

        return DB::transaction(function () use ($organizationId, $policy, $idempotencyKey, $endsAt, $startsAt): Entitlement {
            $entitlement = Entitlement::query()->firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'organization_id' => $organizationId,
                    'product_id' => $policy->product_id,
                    'policy_id' => $policy->getKey(),
                    'capability' => $policy->capability,
                    'status' => 'active',
                    'starts_at' => $startsAt ?? now(),
                    'ends_at' => $endsAt,
                ],
            );

            $this->assertIdempotencyMatches($entitlement, $organizationId, $policy);

            if ($startsAt !== null && (
                $entitlement->status !== 'active'
                || $entitlement->starts_at?->getTimestamp() !== $startsAt->getTimestamp()
                || $entitlement->ends_at?->getTimestamp() !== $endsAt?->getTimestamp()
            )) {
                throw new DomainException('Idempotency key was already used for a different or inactive entitlement term.');
            }

            if ($entitlement->wasRecentlyCreated) {
                $occurredAt = now();
                $payload = [
                    'product_id' => $policy->product_id,
                    'policy_id' => $policy->getKey(),
                    'capability' => $policy->capability,
                    'status' => 'active',
                    ...($startsAt === null ? [] : [
                        'starts_at' => $entitlement->starts_at->toIso8601String(),
                        'ends_at' => $entitlement->ends_at->toIso8601String(),
                    ]),
                ];

                EntitlementLedgerEntry::query()->create([
                    'entitlement_id' => $entitlement->getKey(),
                    'organization_id' => $organizationId,
                    'event_type' => 'entitlement.issued',
                    'payload' => $payload,
                    'occurred_at' => $occurredAt,
                ]);

                $this->events->recordDomainEvent(
                    'entitlement.issued',
                    'entitlement',
                    (string) $entitlement->getKey(),
                    $payload,
                    $organizationId,
                    'entitlement:'.$entitlement->getKey().':issued',
                    $occurredAt,
                );
            }

            return $entitlement;
        });
    }

    private function assertIdempotencyMatches(
        Entitlement $entitlement,
        string $organizationId,
        EntitlementPolicy $policy,
    ): void {
        if (
            $entitlement->organization_id !== $organizationId
            || $entitlement->product_id !== $policy->product_id
            || $entitlement->policy_id !== $policy->getKey()
            || $entitlement->capability !== $policy->capability
        ) {
            throw new DomainException('Idempotency key was already used for a different entitlement request.');
        }
    }
}
