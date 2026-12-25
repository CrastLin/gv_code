<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 进程内实现，用于独立测试与不依赖 Laravel 的脚本；不支持跨进程并发。 */
final class ArrayChallengeStore implements ChallengeStore
{
    /** @var array<string, array{state: ChallengeState, expiresAt: int}> */
    private array $entries = [];

    /** @var callable(): int */
    private $clock;

    public function __construct(private readonly int $claimTtlSeconds = 2592000, ?callable $clock = null)
    {
        $this->clock = $clock ?? static fn () => time();
    }

    public function claim(ChallengeState $state): bool
    {
        $now = ($this->clock)();
        if ($this->liveEntry($state->challengeId, $now) !== null) {
            return false;
        }
        $this->entries[$state->challengeId] = ['state' => $state, 'expiresAt' => $now + $this->claimTtlSeconds];

        return true;
    }

    public function find(string $challengeId): ?ChallengeState
    {
        return $this->liveEntry($challengeId, ($this->clock)())['state'] ?? null;
    }

    public function update(string $challengeId, callable $mutator): mixed
    {
        $now = ($this->clock)();
        $entry = $this->liveEntry($challengeId, $now);
        $current = $entry['state'] ?? null;
        [$next, $result] = $mutator($current);
        if ($next !== null && $next !== $current) {
            $this->entries[$challengeId] = ['state' => $next, 'expiresAt' => $entry['expiresAt'] ?? $now + $this->claimTtlSeconds];
        }

        return $result;
    }

    /** @return array{state: ChallengeState, expiresAt: int}|null */
    private function liveEntry(string $challengeId, int $now): ?array
    {
        $entry = $this->entries[$challengeId] ?? null;
        if ($entry === null) {
            return null;
        }
        if ($entry['expiresAt'] <= $now) {
            unset($this->entries[$challengeId]);

            return null;
        }

        return $entry;
    }
}
