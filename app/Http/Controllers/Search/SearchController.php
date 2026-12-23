<?php

declare(strict_types=1);

namespace App\Http\Controllers\Search;

use App\Http\Controllers\Abstracts\Controller;
use App\Http\Resources\RecordResource;
use App\Models\CustomRecord;
use App\Models\ObjectType;
use App\Models\User;
use App\Support\Search\SearchableObjectTypes;
use App\Support\Search\SearchVisibilityFilter;
use App\Support\Search\VisibleSearchHits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Meilisearch\Client;
use Meilisearch\Contracts\SearchQuery;

class SearchController extends Controller
{
    /**
     * @var int<0, max>
     */
    private int $groupLimit = 8;

    public function __construct(
        private readonly Client $meilisearch,
        private readonly SearchableObjectTypes $searchableTypes,
        private readonly VisibleSearchHits $visibleHits,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CustomRecord::class);

        $user = $this->actingUser($request);

        $validated = $request->validate([
            'q' => ['nullable', 'string'],
        ]);

        $term = trim((string) ($validated['q'] ?? ''));

        if ($term === '') {
            return $this->emptyResponse();
        }

        $queries = [];
        $queryTypes = [];

        foreach ($this->searchableTypes->for($user) as $objectTypeId => $entry) {
            $queries[] = $this->query($user, $term, $objectTypeId, $entry['attributes'], 1);
            $queryTypes[] = $entry;
        }

        if ($queries === []) {
            return $this->emptyResponse();
        }

        return new JsonResponse(['data' => ['groups' => $this->groups(
            $request,
            $user,
            $term,
            $queryTypes,
            $this->meilisearch->multiSearch($queries, null)['results'] ?? [],
        )]]);
    }

    private function emptyResponse(): JsonResponse
    {
        return new JsonResponse(['data' => ['groups' => []]]);
    }

    /**
     * @param  non-empty-list<non-empty-string>  $attributes
     */
    private function query(User $user, string $term, string $objectTypeId, array $attributes, int $page): SearchQuery
    {
        return (new SearchQuery)
            ->setIndexUid((new CustomRecord)->searchableAs())
            ->setQuery($term)
            ->setFilter([SearchVisibilityFilter::forObjectTypes($user, [$objectTypeId])])
            ->setHitsPerPage($this->groupLimit)
            ->setPage($page)
            ->setAttributesToSearchOn($attributes)
            ->setAttributesToRetrieve(['id']);
    }

    /**
     * @param  list<array{objectType: ObjectType, attributes: non-empty-list<non-empty-string>, isRestricted: bool}>  $queryTypes
     * @param  list<array<string, mixed>>  $results
     * @return list<array{objectTypeId: string, type: string, label: string, records: array<int, array<string, mixed>>}>
     */
    private function groups(Request $request, User $user, string $term, array $queryTypes, array $results): array
    {
        $groups = [];

        foreach ($queryTypes as $index => $entry) {
            $objectType = $entry['objectType'];
            $objectTypeId = (string) $objectType->getKey();
            $firstPage = $results[$index] ?? [];

            $bucket = $this->visibleHits->collect(
                $this->groupLimit,
                fn (int $page): array => $this->visibleHits->pageOf(
                    $page === 1 ? $firstPage : ($this->meilisearch->multiSearch([$this->query($user, $term, $objectTypeId, $entry['attributes'], $page)], null)['results'][0] ?? []),
                    $page,
                ),
                static fn (): Builder => CustomRecord::query(),
            );

            if ($bucket === []) {
                continue;
            }

            $groups[] = [
                'objectTypeId' => $objectTypeId,
                'type' => $objectType->slug,
                'label' => $objectType->label,
                'records' => RecordResource::collection($bucket)->resolve($request),
            ];
        }

        return $groups;
    }
}
