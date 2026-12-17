<?php

declare(strict_types=1);

namespace App\DTOs\Tenancy;

readonly class TenantSiteData
{
    /**
     * @param  array{recordName: string, recordValue: string}|null  $domainProof
     */
    public function __construct(
        public string $key,
        public string $labelKey,
        public string $defaultUrl,
        public ?string $domain,
        public bool $isVerified,
        public ?array $domainProof,
        public ?string $editUrl,
        public bool $canUpdateDomain,
        public bool $canVerifyDomain,
    ) {}

    /**
     * @return array{key: string, label: string, defaultUrl: string, domain: string|null, isVerified: bool, domainProof: array{recordName: string, recordValue: string}|null, editUrl: string|null, canUpdateDomain: bool, canVerifyDomain: bool}
     */
    public function toPayload(): array
    {
        return [
            'key' => $this->key,
            'label' => (string) __($this->labelKey),
            'defaultUrl' => $this->defaultUrl,
            'domain' => $this->domain,
            'isVerified' => $this->isVerified,
            'domainProof' => $this->domainProof,
            'editUrl' => $this->editUrl,
            'canUpdateDomain' => $this->canUpdateDomain,
            'canVerifyDomain' => $this->canVerifyDomain,
        ];
    }
}
