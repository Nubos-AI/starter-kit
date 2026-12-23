<?php

declare(strict_types=1);

namespace App\Support\Promotion;

use App\DTOs\ConfigBundle\ConfigBundle;
use App\DTOs\Promotion\BundleDiff;
use App\DTOs\Promotion\PromotionSelection;
use App\Exceptions\Promotion\PromotionNotExecutableException;
use App\Support\ConfigBundle\ArtifactKindRegistry;

class PromotionApprovalPin
{
    public function __construct(private readonly ArtifactDependencyResolver $dependencyResolver) {}

    /**
     * @return array<string, string|null>
     */
    public function of(PromotionSelection $selection, ConfigBundle $source, BundleDiff $diff): array
    {
        $sourceHashes = [];

        foreach ($diff->diffs as $entry) {
            $sourceHashes[ArtifactKindRegistry::identifierFor($entry->kind, $entry->key)] = $entry->sourceHash;
        }

        $pinned = [];

        foreach ($this->dependencyResolver->resolve($selection, $source, $diff)->selection->pairs as $pair) {
            $identifier = ArtifactKindRegistry::identifierFor($pair['kind'], $pair['key']);
            $pinned[$identifier] = $sourceHashes[$identifier] ?? null;
        }

        ksort($pinned);

        return $pinned;
    }

    /**
     * @param  array<array-key, mixed>|null  $pinned
     *
     * @throws PromotionNotExecutableException
     */
    public function assertUnchanged(?array $pinned, PromotionSelection $selection, ConfigBundle $source, BundleDiff $diff): void
    {
        $current = $this->of($selection, $source, $diff);
        $approved = $pinned ?? [];

        ksort($approved);

        if ($pinned !== null && $approved === $current) {
            return;
        }

        $changed = [];

        foreach (array_unique([...array_map(strval(...), array_keys($approved)), ...array_keys($current)]) as $identifier) {
            if (!array_key_exists($identifier, $approved) || !array_key_exists($identifier, $current) || $approved[$identifier] !== $current[$identifier]) {
                $changed[] = $identifier;
            }
        }

        throw PromotionNotExecutableException::approvedContentChanged($changed);
    }
}
