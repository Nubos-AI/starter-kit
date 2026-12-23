<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Enums\Audit\ActorType;
use InvalidArgumentException;

class ActorDescriptor
{
    public static string $typePattern = '/\A[a-z][a-z0-9_]{0,39}\z/';

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        public readonly string $type,
        public readonly string $id,
        public readonly ?ActorDescriptor $onBehalfOf = null,
    ) {
        if (preg_match(self::$typePattern, $type) !== 1 || ActorType::tryFrom($type) instanceof ActorType) {
            throw new InvalidArgumentException("The actor type [{$type}] is reserved or malformed.");
        }

        if ($id === '') {
            throw new InvalidArgumentException("An actor of type [{$type}] needs an identifier.");
        }
    }

    public function isSameAs(ActorDescriptor $actor): bool
    {
        return $this->type === $actor->type && $this->id === $actor->id;
    }

    public function actsOnBehalfOf(ActorDescriptor $actor): bool
    {
        return $this->onBehalfOf instanceof ActorDescriptor && $this->onBehalfOf->isSameAs($actor);
    }
}
