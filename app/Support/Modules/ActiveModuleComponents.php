<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Contracts\Modules\PrioritizedComponentInterface;
use App\Support\Tenancy\TenantContext;
use Generator;
use IteratorAggregate;

/**
 * @template TComponent of object
 *
 * @implements IteratorAggregate<int, TComponent>
 */
class ActiveModuleComponents implements IteratorAggregate
{
    /**
     * @param  class-string<TComponent>  $contract
     * @param  iterable<mixed>  $components
     */
    public function __construct(
        private readonly RegisteredModuleComponents $registered,
        private readonly string $contract,
        private readonly iterable $components,
        private readonly bool $isUnfilteredWithoutTenant = false,
        private readonly bool $isPrioritized = false,
    ) {}

    /**
     * @return Generator<int, TComponent>
     */
    public function getIterator(): Generator
    {
        $typed = [];

        foreach ($this->components as $component) {
            if ($component instanceof $this->contract) {
                $typed[] = $component;
            }
        }

        $active = $this->isUnfilteredWithoutTenant && TenantContext::current() === null ? $typed : $this->registered->only($typed);

        if ($this->isPrioritized) {
            usort($active, fn (object $left, object $right): int => [$this->priorityOf($right), $left::class] <=> [$this->priorityOf($left), $right::class]);
        }

        yield from $active;
    }

    private function priorityOf(object $component): int
    {
        return $component instanceof PrioritizedComponentInterface ? $component->priority() : 0;
    }
}
