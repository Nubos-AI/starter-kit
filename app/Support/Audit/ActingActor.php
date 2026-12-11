<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Closure;
use Illuminate\Contracts\Container\Container;

class ActingActor
{
    public static string $binding = 'current_external_actor';

    public function __construct(private readonly Container $container) {}

    public function current(): ?ActorDescriptor
    {
        if (!$this->container->bound(self::$binding)) {
            return null;
        }

        $actor = $this->container->make(self::$binding);

        return $actor instanceof ActorDescriptor ? $actor : null;
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function runAs(ActorDescriptor $actor, Closure $callback): mixed
    {
        $previous = $this->current();
        $effective = $previous instanceof ActorDescriptor && $previous->actsOnBehalfOf($actor) ? $previous : $actor;
        $this->container->instance(self::$binding, $effective);

        try {
            return $callback();
        } finally {
            $this->container->forgetInstance(self::$binding);

            if ($previous instanceof ActorDescriptor) {
                $this->container->instance(self::$binding, $previous);
            }
        }
    }
}
