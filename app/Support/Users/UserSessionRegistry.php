<?php

declare(strict_types=1);

namespace App\Support\Users;

use App\Models\User;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

class UserSessionRegistry
{
    public function __construct(
        private readonly CacheRepository $cache,
        private readonly ConfigRepository $config,
    ) {}

    public function remember(User $user, string $sessionId): void
    {
        $this->store($user, array_values(array_unique([...$this->sessionIdsOf($user), $sessionId])));
    }

    /**
     * @param  list<string>  $sessionIds
     */
    public function replace(User $user, array $sessionIds): void
    {
        if ($sessionIds === []) {
            $this->cache->forget($this->key($user));

            return;
        }

        $this->store($user, $sessionIds);
    }

    /**
     * @return list<string>
     */
    public function sessionIdsOf(User $user): array
    {
        $stored = $this->cache->get($this->key($user));

        return is_array($stored) ? array_values(array_filter($stored, is_string(...))) : [];
    }

    /**
     * @param  list<string>  $sessionIds
     */
    private function store(User $user, array $sessionIds): void
    {
        $this->cache->put($this->key($user), $sessionIds, (int) $this->config->get('session.lifetime', 120) * 60);
    }

    private function key(User $user): string
    {
        return "user-sessions:{$user->getKey()}";
    }
}
