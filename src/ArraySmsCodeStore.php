<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 进程内实现，用于独立测试与不依赖 Laravel 的脚本；不支持跨进程并发。 */
final class ArraySmsCodeStore implements SmsCodeStore
{
    /** @var array<string, int> */
    private array $cooldownUntil = [];

    /** @var array<string, array{code: string, expiresAt: int}> */
    private array $codes = [];

    /** @var callable(): int */
    private $clock;

    public function __construct(private readonly int $cooldownSeconds, ?callable $clock = null)
    {
        $this->clock = $clock ?? static fn () => time();
    }

    public function canSend(string $phone): bool
    {
        $now = ($this->clock)();
        if (($this->cooldownUntil[$phone] ?? 0) > $now) {
            return false;
        }
        $this->cooldownUntil[$phone] = $now + $this->cooldownSeconds;

        return true;
    }

    public function saveCode(string $phone, string $code, int $ttlSeconds): void
    {
        $this->codes[$phone] = ['code' => $code, 'expiresAt' => ($this->clock)() + $ttlSeconds];
    }

    public function getCode(string $phone): ?string
    {
        $entry = $this->codes[$phone] ?? null;
        if ($entry === null || $entry['expiresAt'] <= ($this->clock)()) {
            return null;
        }

        return $entry['code'];
    }
}
