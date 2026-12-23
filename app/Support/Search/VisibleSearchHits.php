<?php

declare(strict_types=1);

namespace App\Support\Search;

use App\Models\CustomRecord;
use Closure;
use Illuminate\Database\Eloquent\Builder;

class VisibleSearchHits
{
    private int $maxPages = 5;

    /**
     * @param  Closure(int): array{ids: list<string>, hasMore: bool}  $page
     * @param  Closure(): Builder<CustomRecord>  $records
     * @return list<CustomRecord>
     */
    public function collect(int $limit, Closure $page, Closure $records): array
    {
        $visible = [];

        for ($number = 1; $number <= $this->maxPages && count($visible) < $limit; $number++) {
            $hits = $page($number);
            $visible = [...$visible, ...$this->inIndexOrder($hits['ids'], $records)];

            if (!$hits['hasMore']) {
                break;
            }
        }

        return array_slice($visible, 0, $limit);
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array{ids: list<string>, hasMore: bool}
     */
    public function pageOf(array $result, int $page): array
    {
        $hits = is_array($result['hits'] ?? null) ? $result['hits'] : [];
        $ids = [];

        foreach ($hits as $hit) {
            if (is_array($hit) && isset($hit['id'])) {
                $ids[] = (string) $hit['id'];
            }
        }

        return ['ids' => $ids, 'hasMore' => $page < (int) ($result['totalPages'] ?? 0)];
    }

    /**
     * @param  list<string>  $ids
     * @param  Closure(): Builder<CustomRecord>  $records
     * @return list<CustomRecord>
     */
    private function inIndexOrder(array $ids, Closure $records): array
    {
        if ($ids === []) {
            return [];
        }

        $loaded = $records()->whereIn('custom_records.id', $ids)->get()->keyBy(static fn (CustomRecord $record): string => (string) $record->getKey());
        $ordered = [];

        foreach ($ids as $id) {
            $record = $loaded->get($id);

            if ($record instanceof CustomRecord) {
                $ordered[] = $record;
            }
        }

        return $ordered;
    }
}
