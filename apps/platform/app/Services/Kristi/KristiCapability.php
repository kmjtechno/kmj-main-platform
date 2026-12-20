<?php

declare(strict_types=1);

namespace App\Services\Kristi;

final readonly class KristiCapability
{
    public function __construct(
        public string $id,
        public string $label,
        public string $domain,
        public KristiRiskTier $tier,
        public bool $mobileVisible = true,
        public bool $requiresExactSha = false,
    ) {}

    /** @return array{id: string, label: string, domain: string, tier: string, mobile_visible: bool, requires_exact_sha: bool} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'domain' => $this->domain,
            'tier' => $this->tier->value,
            'mobile_visible' => $this->mobileVisible,
            'requires_exact_sha' => $this->requiresExactSha,
        ];
    }
}
