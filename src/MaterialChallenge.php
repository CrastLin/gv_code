<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 素材清单中的一条挑战；expectedHash 只留在服务端。 */
final class MaterialChallenge
{
    /** @param list<array{tileId: string, image: string, alt: string}> $tiles */
    public function __construct(
        public readonly string $challengeId,
        public readonly string $nonce,
        public readonly string $prompt,
        public readonly array $tiles,
        public readonly int $selectCount,
        public readonly string $expectedHash,
    ) {
    }

    /** 下发给前端的数据，不含 expectedHash。 */
    public function toPublicArray(): array
    {
        return [
            'challengeId' => $this->challengeId,
            'nonce' => $this->nonce,
            'prompt' => $this->prompt,
            'tiles' => $this->tiles,
            'selectCount' => $this->selectCount,
        ];
    }
}
