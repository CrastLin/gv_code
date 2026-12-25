<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 契约 docs/CONTRACT.md 第 2 节的唯一实现；CLI、后端、测试向量必须共用本公式。 */
final class CanonicalHasher
{
    public const PREFIX = 'CAPTCHA_V1';

    public function __construct(private readonly string $secret)
    {
    }

    /** @param list<string> $orderedTileIds */
    public static function canonical(string $challengeId, string $nonce, array $orderedTileIds): string
    {
        return self::PREFIX . '|' . $challengeId . '|' . $nonce . '|' . implode(',', $orderedTileIds);
    }

    /** @param list<string> $orderedTileIds */
    public function make(string $challengeId, string $nonce, array $orderedTileIds): string
    {
        return hash_hmac('sha256', self::canonical($challengeId, $nonce, $orderedTileIds), $this->secret);
    }
}
