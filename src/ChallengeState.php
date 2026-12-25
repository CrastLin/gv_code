<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 一次性挑战的服务端状态；只存在于缓存，绝不下发到前端。 */
final class ChallengeState
{
    public const REASON_VERIFIED = 'verified';
    public const REASON_ATTEMPTS = 'attempts';

    private const REASONS = [self::REASON_VERIFIED, self::REASON_ATTEMPTS];

    public function __construct(
        public readonly string $challengeId,
        public readonly string $nonce,
        public readonly int $issuedAt,
        public readonly int $expiresAt,
        public readonly int $attempts = 0,
        public readonly bool $consumed = false,
        public readonly string $consumedReason = '',
    ) {
    }

    public function isExpired(int $now): bool
    {
        return $now > $this->expiresAt;
    }

    public function withAttempts(int $attempts): self
    {
        return new self($this->challengeId, $this->nonce, $this->issuedAt, $this->expiresAt, $attempts, $this->consumed, $this->consumedReason);
    }

    public function withConsumed(string $reason): self
    {
        if (!in_array($reason, self::REASONS, true)) {
            throw new \InvalidArgumentException('未知的挑战消费原因');
        }

        return new self($this->challengeId, $this->nonce, $this->issuedAt, $this->expiresAt, $this->attempts, true, $reason);
    }

    /** @return array{challengeId: string, nonce: string, issuedAt: int, expiresAt: int, attempts: int, consumed: bool, consumedReason: string} */
    public function toArray(): array
    {
        return [
            'challengeId' => $this->challengeId,
            'nonce' => $this->nonce,
            'issuedAt' => $this->issuedAt,
            'expiresAt' => $this->expiresAt,
            'attempts' => $this->attempts,
            'consumed' => $this->consumed,
            'consumedReason' => $this->consumedReason,
        ];
    }

    /** @param array<mixed, mixed> $data */
    public static function fromArray(array $data): self
    {
        $valid = is_string($data['challengeId'] ?? null)
            && is_string($data['nonce'] ?? null)
            && is_int($data['issuedAt'] ?? null)
            && is_int($data['expiresAt'] ?? null)
            && is_int($data['attempts'] ?? null)
            && is_bool($data['consumed'] ?? null)
            && is_string($data['consumedReason'] ?? null);
        if (!$valid) {
            throw new \RuntimeException('挑战状态缓存数据损坏');
        }

        return new self($data['challengeId'], $data['nonce'], $data['issuedAt'], $data['expiresAt'], $data['attempts'], $data['consumed'], $data['consumedReason']);
    }
}
