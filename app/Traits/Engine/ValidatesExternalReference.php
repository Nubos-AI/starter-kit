<?php

declare(strict_types=1);

namespace App\Traits\Engine;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

trait ValidatesExternalReference
{
    /**
     * @return list<string|Unique>
     */
    private function externalReferenceRules(string $tenantId, ?string $recordId = null): array
    {
        return [
            'nullable',
            'string',
            'max:255',
            Rule::unique('custom_records', 'external_reference_id')
                ->where('tenant_id', $tenantId)
                ->whereNull('deleted_at')
                ->ignore($recordId),
        ];
    }
}
