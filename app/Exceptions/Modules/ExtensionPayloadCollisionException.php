<?php

declare(strict_types=1);

namespace App\Exceptions\Modules;

use LogicException;

class ExtensionPayloadCollisionException extends LogicException
{
    public function __construct(
        public readonly string $hook,
        public readonly string $key,
        public readonly string $first,
        public readonly string $second,
    ) {
        parent::__construct("Record extensions [{$first}] and [{$second}] both contribute the payload key [{$key}] to [{$hook}].");
    }
}
