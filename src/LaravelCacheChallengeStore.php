<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

/** Laravel 缓存实现；默认 file 驱动，多节点部署应换 Redis/数据库驱动。 */
final class LaravelCacheChallengeStore implements ChallengeStore
{
    private readonly LockProvider $locks;

    public function __construct(
        private readonly CacheRepository $cache,
        private readonly string $prefix,
        private readonly int $claimTtlSeconds,
        private readonly int $lockSeconds = 5,
        private readonly int $blockSeconds = 3,
    ) {
        // Laravel 的 Repository 包装器通过 __call 转发 lock() 给底层 store，自身并未实现 LockProvider 接口。
        $locks = $cache instanceof LockProvider
            ? $cache
            : (method_exists($cache, 'getStore') && $cache->getStore() instanceof LockProvider ? $cache->getStore() : null);
        if (!$locks instanceof LockProvider) {
            throw new \InvalidArgumentException('验证码缓存驱动必须支持原子锁');
        }
        $this->locks = $locks;
    }

    public function claim(ChallengeState $state): bool
    {
        return $this->cache->add($this->key($state->challengeId), $state->toArray(), $this->claimTtlSeconds);
    }

    public function find(string $challengeId): ?ChallengeState
    {
        $raw = $this->cache->get($this->key($challengeId));

        return is_array($raw) ? ChallengeState::fromArray($raw) : null;
    }

    public function update(string $challengeId, callable $mutator): mixed
    {
        $lock = $this->locks->lock($this->key($challengeId) . ':lock', $this->lockSeconds);

        return $lock->block($this->blockSeconds, function () use ($challengeId, $mutator): mixed {
            $state = $this->find($challengeId);
            [$next, $result] = $mutator($state);
            // 状态未变化时不回写，避免被反复请求的失效挑战不断续期。
            if ($next !== null && $next !== $state) {
                $this->cache->put($this->key($challengeId), $next->toArray(), $this->claimTtlSeconds);
            }

            return $result;
        });
    }

    private function key(string $challengeId): string
    {
        return $this->prefix . '.challenge.' . $challengeId;
    }
}
