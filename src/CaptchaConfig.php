<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

final class CaptchaConfig
{
    public const SECRET_ENV = 'CAPTCHA_SECRET';
    public const MIN_SECRET_BYTES = 32;

    public function __construct(
        public readonly string $secret,
        public readonly string $materialsPath,
        public readonly int $ttl = 300,
        public readonly int $maxAttempts = 5,
        public readonly int $claimTtl = 2592000,
        public readonly int $smsCodeTtl = 300,
        public readonly int $smsCooldown = 60,
        public readonly string $cachePrefix = 'captcha.idiom',
    ) {
        if (strlen($secret) < self::MIN_SECRET_BYTES) {
            throw new \InvalidArgumentException(self::SECRET_ENV . ' 必须配置且不少于 32 字节');
        }
        if ($materialsPath === '') {
            throw new \InvalidArgumentException('captcha.materials_path 不能为空');
        }
        foreach (['ttl' => $ttl, 'max_attempts' => $maxAttempts, 'claim_ttl' => $claimTtl, 'sms_code_ttl' => $smsCodeTtl, 'sms_cooldown' => $smsCooldown] as $name => $value) {
            if ($value <= 0) {
                throw new \InvalidArgumentException("captcha.{$name} 必须为正整数");
            }
        }
        if ($cachePrefix === '') {
            throw new \InvalidArgumentException('captcha.cache_prefix 不能为空');
        }
    }

    /** @param array<string, mixed> $options */
    public static function fromArray(array $options): self
    {
        $secret = $options['secret'] ?? getenv(self::SECRET_ENV);
        $int = static fn (string $key, int $default): int => isset($options[$key]) ? (int) $options[$key] : $default;

        return new self(
            secret: is_string($secret) ? $secret : '',
            materialsPath: (string) ($options['materials_path'] ?? ''),
            ttl: $int('ttl', 300),
            maxAttempts: $int('max_attempts', 5),
            claimTtl: $int('claim_ttl', 2592000),
            smsCodeTtl: $int('sms_code_ttl', 300),
            smsCooldown: $int('sms_cooldown', 60),
            cachePrefix: (string) ($options['cache_prefix'] ?? 'captcha.idiom'),
        );
    }
}
