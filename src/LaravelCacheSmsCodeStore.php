<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

use Illuminate\Contracts\Cache\Repository as CacheRepository;

final class LaravelCacheSmsCodeStore implements SmsCodeStore
{
    /** 取回短信验证码时使用的键：{prefix}.sms.code.{phone}。 */
    public static function codeKey(string $prefix, string $phone): string
    {
        return $prefix . '.sms.code.' . $phone;
    }

    public function __construct(
        private readonly CacheRepository $cache,
        private readonly string $prefix,
        private readonly int $cooldownSeconds,
    ) {
    }

    public function canSend(string $phone): bool
    {
        return $this->cache->add($this->prefix . '.sms.cooldown.' . $phone, time(), $this->cooldownSeconds);
    }

    public function saveCode(string $phone, string $code, int $ttlSeconds): void
    {
        $this->cache->put(self::codeKey($this->prefix, $phone), $code, $ttlSeconds);
    }
}
