<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/**
 * 生成成语点选素材清单。
 * 密钥必须与服务端 CAPTCHA_SECRET 相同；输出含 expectedHash，必须位于 Web 根目录之外。
 */
final class MaterialGenerator
{
    private const RELATIVE_PATH = '#^[A-Za-z0-9_\-./]+$#';
    private const IDIOM = '/^[\x{4e00}-\x{9fff}]{2,9}$/u';

    /** @param array<string, mixed> $options */
    public function generate(array $options): array
    {
        $input = (string) ($options['input'] ?? '');
        $raw = $input !== '' ? @file_get_contents($input) : false;
        if ($raw === false) {
            throw new \InvalidArgumentException('题库文件不可读：' . $input);
        }
        $source = json_decode($raw, true);
        if (!is_array($source) || !is_array($source['idioms'] ?? null) || $source['idioms'] === []) {
            throw new \InvalidArgumentException('题库必须是 {"idioms": [...]} 且至少包含一个成语');
        }

        $copies = $this->integer($options, 'copies', 1, 100, 1);
        $distractors = $this->integer($options, 'distractors', 0, 5, 2);
        $baseUrl = rtrim((string) ($options['image-base-url'] ?? '/idioms'), '/');
        if ($baseUrl === '' || $baseUrl[0] !== '/') {
            throw new \InvalidArgumentException('--image-base-url 必须以 / 开头');
        }

        $secret = $this->resolveSecret($options);
        $hasher = new CanonicalHasher($secret);

        // 先收齐全部成语再取干扰图块，否则第一个成语取不到其他成语的字图。
        $idioms = [];
        $tileSources = [];
        $ownCharsList = [];
        $charByTileId = [];
        foreach (array_values($source['idioms']) as $idiomIndex => $entry) {
            if (!is_array($entry)) {
                throw new \InvalidArgumentException('题库第 ' . ($idiomIndex + 1) . ' 项必须是对象');
            }
            $idiom = is_string($entry['idiom'] ?? null) ? $entry['idiom'] : '';
            $images = $entry['images'] ?? null;
            if (preg_match(self::IDIOM, $idiom) !== 1 || !is_array($images) || count($images) * 3 !== strlen($idiom)) {
                throw new \InvalidArgumentException('题库第 ' . ($idiomIndex + 1) . ' 项的 idiom/images 不匹配');
            }

            $characters = preg_split('//u', $idiom, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $answerTiles = [];
            foreach (array_values($images) as $index => $image) {
                if (!is_string($image) || preg_match(self::RELATIVE_PATH, $image) !== 1 || str_starts_with($image, '/') || str_contains($image, '..')) {
                    throw new \InvalidArgumentException("题库第 " . ($idiomIndex + 1) . ' 项的图片路径不合法：只能是小写字母、数字、-_./ 组成的相对路径');
                }
                $tile = $this->tile($idiom, $index, $baseUrl, $image);
                $answerTiles[] = $tile;
                $charByTileId[$tile['tileId']] = $characters[$index] ?? '';
            }
            $idioms[] = $idiom;
            $tileSources[] = $answerTiles;
            $ownCharsList[$idiomIndex] = $characters;
        }

        $items = [];
        foreach ($tileSources as $idiomIndex => $answerTiles) {
            $idiom = $idioms[$idiomIndex];
            for ($copy = 1; $copy <= $copies; $copy++) {
                $challengeId = 'ch_' . substr(hash('sha256', 'challenge|' . $idiom . '|' . $copy), 0, 16);
                $nonce = bin2hex(random_bytes(16));
                $orderedTileIds = array_column($answerTiles, 'tileId');
                $items[] = [
                    'challengeId' => $challengeId,
                    'nonce' => $nonce,
                    'prompt' => $idiom,
                    'tiles' => $this->decorate($this->shuffle($answerTiles), $this->pickDistractors($tileSources, $idiomIndex, $distractors, $ownCharsList[$idiomIndex], $charByTileId)),
                    'selectCount' => count($answerTiles),
                    'expectedHash' => $hasher->make($challengeId, $nonce, $orderedTileIds),
                ];
            }
        }

        return [
            'version' => 1,
            'hashAlgorithm' => 'HMAC-SHA256',
            'generatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'idiomCount' => count($tileSources),
            'items' => $items,
        ];
    }

    /** @param array<string, mixed> $document */
    public function write(string $output, array $document, bool $force = false, bool $allowWebRoot = false): void
    {
        if ($output === '') {
            throw new \InvalidArgumentException('输出路径不能为空');
        }
        $dir = dirname($output);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('输出目录创建失败：' . $dir);
        }
        $realDir = realpath($dir);
        $path = str_replace('\\', '/', ($realDir !== false ? $realDir : $dir) . '/' . basename($output));
        if (!$allowWebRoot && preg_match('#(^|/)(public|htdocs|www|webroot)(/|$)#i', $path) === 1) {
            throw new \InvalidArgumentException('输出路径位于 Web 根目录内，素材含 expectedHash 不得公开；确需如此请加 --allow-web-root');
        }
        if (!$force && is_file($output)) {
            throw new \InvalidArgumentException('输出文件已存在，覆盖请加 --force');
        }

        $json = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false || file_put_contents($output, $json . PHP_EOL, LOCK_EX) === false) {
            throw new \RuntimeException('素材清单写入失败');
        }
    }

    /** @param array<string, mixed> $options */
    private function resolveSecret(array $options): string
    {
        if (isset($options['secret']) && is_string($options['secret']) && $options['secret'] !== '') {
            if (strlen($options['secret']) < 32) {
                throw new \InvalidArgumentException('secret 必须不少于 32 字节');
            }

            return $options['secret'];
        }
        $secretEnv = (string) ($options['secret-env'] ?? 'CAPTCHA_SECRET');
        $secret = getenv($secretEnv);
        if (!is_string($secret) || $secret === '') {
            $secret = $_SERVER[$secretEnv] ?? $_ENV[$secretEnv] ?? false;
        }
        if (!is_string($secret) || strlen($secret) < 32) {
            throw new \InvalidArgumentException('环境变量 ' . $secretEnv . ' 必须设置且不少于 32 字节');
        }

        return $secret;
    }

    private function tile(string $idiom, int $index, string $baseUrl, string $image): array
    {
        // tileId 与图片内容一一对应但不暴露字序；同一成语的 tileId 在所有副本中保持稳定。
        return ['tileId' => 't_' . substr(hash('sha256', 'tile|' . $idiom . '|' . $index), 0, 8), 'image' => $baseUrl . '/' . $image];
    }

    /** @param list<array{tileId: string, image: string}> $tiles */
    private function decorate(array $tiles, array $distractors): array
    {
        $decorated = [];
        foreach ($this->shuffle(array_merge($tiles, $distractors)) as $position => $tile) {
            $decorated[] = ['tileId' => $tile['tileId'], 'image' => $tile['image'], 'alt' => '候选图块 ' . ($position + 1)];
        }

        return $decorated;
    }

    /**
     * 从其他成语中挑干扰图块：排除与目标成语同字的图块，并保证干扰字互不重复，避免视觉同字误判。
     *
     * @param list<list<array{tileId: string, image: string}>> $tileSources
     * @param list<string> $ownChars
     * @param array<string, string> $charByTileId
     */
    private function pickDistractors(array $tileSources, int $ownIndex, int $count, array $ownChars, array $charByTileId): array
    {
        if ($count <= 0) {
            return [];
        }

        $pool = [];
        foreach ($tileSources as $index => $tiles) {
            if ($index !== $ownIndex) {
                foreach ($tiles as $tile) {
                    $char = $charByTileId[$tile['tileId']] ?? '';
                    if ($char !== '' && !in_array($char, $ownChars, true)) {
                        $pool[] = ['tile' => $tile, 'char' => $char];
                    }
                }
            }
        }
        if ($pool === []) {
            return [];
        }

        $picked = [];
        $usedChars = [];
        while (count($picked) < $count && $pool !== []) {
            $candidate = $pool[$key = random_int(0, count($pool) - 1)];
            unset($pool[$key]);
            $pool = array_values($pool);
            if (isset($usedChars[$candidate['char']])) {
                continue;
            }
            $usedChars[$candidate['char']] = true;
            $picked[] = $candidate['tile'];
        }

        return $picked;
    }

    /** @template T @param list<T> $items @return list<T> */
    private function shuffle(array $items): array
    {
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }

    /** @param array<string, mixed> $options */
    private function integer(array $options, string $key, int $min, int $max, int $default): int
    {
        $value = $options[$key] ?? $default;
        $str = is_scalar($value) ? (string) $value : '';
        if (!preg_match('/^(0|[1-9][0-9]{0,3})$/', $str) || (int) $str < $min || (int) $str > $max) {
            throw new \InvalidArgumentException("--{$key} 必须是 {$min} 到 {$max} 之间的整数");
        }

        return (int) $str;
    }
}
