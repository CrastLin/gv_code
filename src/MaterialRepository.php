<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 读取并校验 CLI 生成的素材清单；文件必须位于 Web 根目录之外。 */
final class MaterialRepository
{
    private const CHALLENGE_ID = '/^[A-Za-z0-9_-]{1,64}$/';
    private const TILE_ID = '/^[A-Za-z0-9_-]{1,32}$/';
    private const NONCE = '/^[0-9a-f]{32}$/';
    private const HEX_64 = '/^[0-9a-f]{64}$/';
    private const IMAGE_PATH = '~^/[A-Za-z0-9._/-]+$~';
    private const MAX_ITEMS = 10000;

    /** @var array<string, MaterialChallenge>|null */
    private ?array $items = null;

    public function __construct(private readonly string $path)
    {
    }

    /** @return array<string, MaterialChallenge> 键为 challengeId */
    public function all(): array
    {
        return $this->items ??= $this->load();
    }

    public function find(string $challengeId): ?MaterialChallenge
    {
        return $this->all()[$challengeId] ?? null;
    }

    /** @return array<string, MaterialChallenge> */
    private function load(): array
    {
        $raw = @file_get_contents($this->path);
        if ($raw === false) {
            throw new \RuntimeException('素材清单不可读');
        }
        $document = json_decode($raw, true);
        if (!is_array($document) || ($document['version'] ?? null) !== 1 || !is_array($document['items'] ?? null)) {
            throw new \RuntimeException('素材清单格式不合法');
        }
        if (count($document['items']) > self::MAX_ITEMS) {
            throw new \RuntimeException('素材清单条目过多');
        }

        $items = [];
        foreach ($document['items'] as $item) {
            $material = $this->parseItem(is_array($item) ? $item : []);
            if (isset($items[$material->challengeId])) {
                throw new \RuntimeException('素材清单 challengeId 重复');
            }
            $items[$material->challengeId] = $material;
        }

        return $items;
    }

    /** @param array<mixed, mixed> $item */
    private function parseItem(array $item): MaterialChallenge
    {
        $string = static fn (string $key): string => is_string($item[$key] ?? null) ? $item[$key] : '';
        $challengeId = $string('challengeId');
        $nonce = $string('nonce');
        $prompt = $string('prompt');
        $expectedHash = $string('expectedHash');
        $selectCount = $item['selectCount'] ?? null;

        if (preg_match(self::CHALLENGE_ID, $challengeId) !== 1 || preg_match(self::NONCE, $nonce) !== 1) {
            throw new \RuntimeException('素材清单 challengeId/nonce 不合法');
        }
        if ($prompt === '' || strlen($prompt) > 256 || preg_match(self::HEX_64, $expectedHash) !== 1) {
            throw new \RuntimeException('素材清单 prompt/expectedHash 不合法');
        }
        if (!is_int($selectCount) || $selectCount < 1 || !is_array($item['tiles'] ?? null)) {
            throw new \RuntimeException('素材清单 selectCount/tiles 不合法');
        }

        return new MaterialChallenge(
            challengeId: $challengeId,
            nonce: $nonce,
            prompt: $prompt,
            tiles: $this->parseTiles($item['tiles'], $selectCount),
            selectCount: $selectCount,
            expectedHash: $expectedHash,
        );
    }

    /** @param array<mixed, mixed> $tiles */
    private function parseTiles(array $tiles, int $selectCount): array
    {
        $count = count($tiles);
        if ($count < 4 || $count > 9 || $selectCount > $count) {
            throw new \RuntimeException('素材清单图块数量不合法');
        }

        $parsed = [];
        $seen = [];
        foreach ($tiles as $tile) {
            if (!is_array($tile)) {
                throw new \RuntimeException('素材清单图块不合法');
            }
            $tileId = is_string($tile['tileId'] ?? null) ? $tile['tileId'] : '';
            $image = is_string($tile['image'] ?? null) ? $tile['image'] : '';
            $alt = is_string($tile['alt'] ?? null) ? $tile['alt'] : '';
            $valid = preg_match(self::TILE_ID, $tileId) === 1
                && preg_match(self::IMAGE_PATH, $image) === 1
                && !str_contains($image, '..')
                && $alt !== '' && strlen($alt) <= 256;
            if (!$valid || isset($seen[$tileId])) {
                throw new \RuntimeException('素材清单图块不合法');
            }
            $seen[$tileId] = true;
            $parsed[] = ['tileId' => $tileId, 'image' => $image, 'alt' => $alt];
        }

        return $parsed;
    }
}
