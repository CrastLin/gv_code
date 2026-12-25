<?php

declare(strict_types=1);

namespace Crastlin\GvCode\Tests\Unit;

use Crastlin\GvCode\CanonicalHasher;
use Crastlin\GvCode\MaterialGenerator;
use Crastlin\GvCode\MaterialRepository;
use PHPUnit\Framework\TestCase;

final class CommonMaterialLibraryTest extends TestCase
{
    private const SECRET = 'test-only-secret-for-common-material-library-32b';

    public function testCommonLibraryHas300IdiomsAndAllTileSvgsExist(): void
    {
        $root = dirname(__DIR__, 2);
        $doc = json_decode((string) file_get_contents($root . '/resources/materials/idioms.common.json'), true);

        self::assertIsArray($doc['idioms'] ?? null);
        self::assertCount(300, $doc['idioms']);

        $seenIdioms = [];
        $seenPaths = [];
        foreach ($doc['idioms'] as $entry) {
            self::assertMatchesRegularExpression('/^[\x{4e00}-\x{9fff}]{4}$/u', $entry['idiom']);
            self::assertArrayNotHasKey($entry['idiom'], $seenIdioms, '成语不可重复');
            $seenIdioms[$entry['idiom']] = true;

            self::assertCount(4, $entry['images']);
            foreach ($entry['images'] as $relative) {
                self::assertMatchesRegularExpression('#^[A-Za-z0-9_\-./]+$#', $relative);
                self::assertStringNotContainsString('..', $relative);
                self::assertArrayNotHasKey($relative, $seenPaths, '图片路径不可重复');
                $seenPaths[$relative] = true;
                self::assertFileExists($root . '/resources/assets/idioms/' . $relative);
            }
        }
    }

    public function testDistractorsNeverShareCharactersWithPromptOrEachOther(): void
    {
        $root = dirname(__DIR__, 2);
        $source = json_decode((string) file_get_contents($root . '/resources/materials/idioms.common.json'), true);

        // 还原 tileId -> 汉字 映射，用于校验干扰图块上的汉字。
        $charByTileId = [];
        $answerIdsByIdiom = [];
        foreach ($source['idioms'] as $entry) {
            $chars = preg_split('//u', $entry['idiom'], -1, PREG_SPLIT_NO_EMPTY);
            $ids = [];
            foreach ($entry['images'] as $index => $_) {
                $tileId = 't_' . substr(hash('sha256', 'tile|' . $entry['idiom'] . '|' . $index), 0, 8);
                $charByTileId[$tileId] = $chars[$index];
                $ids[] = $tileId;
            }
            $answerIdsByIdiom[$entry['idiom']] = $ids;
        }

        $generator = new MaterialGenerator();
        $doc = $generator->generate([
            'input' => $root . '/resources/materials/idioms.common.json',
            'secret' => self::SECRET,
            'copies' => '3',
            'distractors' => '3',
        ]);
        self::assertCount(900, $doc['items']);

        $hasher = new CanonicalHasher(self::SECRET);
        $repoPath = sys_get_temp_dir() . '/gv-code-common-test-' . uniqid() . '/materials.json';
        $generator->write($repoPath, $doc);
        $repo = new MaterialRepository($repoPath);
        self::assertCount(900, $repo->all());

        foreach ($doc['items'] as $item) {
            $prompt = $item['prompt'];
            $answerIds = $answerIdsByIdiom[$prompt];
            $answerLookup = array_fill_keys($answerIds, true);
            $promptChars = preg_split('//u', $prompt, -1, PREG_SPLIT_NO_EMPTY);

            self::assertCount(7, $item['tiles']);
            $distractorChars = [];
            foreach ($item['tiles'] as $tile) {
                if (isset($answerLookup[$tile['tileId']])) {
                    continue;
                }
                $char = $charByTileId[$tile['tileId']];
                self::assertNotContains($char, $promptChars, '干扰字不得与答案成语汉字相同');
                self::assertNotContains($char, $distractorChars, '同一题目内干扰字不得重复');
                $distractorChars[] = $char;
            }
            self::assertCount(3, $distractorChars);

            // 正确顺序点击答案 tileId 必须能通过 HMAC 校验。
            self::assertSame($item['expectedHash'], $hasher->make($item['challengeId'], $item['nonce'], $answerIds));
        }

        @unlink($repoPath);
        @rmdir(dirname($repoPath));
    }

    public function testDistractorsGracefullyShrinkWhenCharacterPoolInsufficient(): void
    {
        $tmp = sys_get_temp_dir() . '/gv-code-small-idioms-' . uniqid() . '.json';
        // 两个成语共享全部 4 个汉字但顺序不同：没有任何合法干扰字可用。
        file_put_contents($tmp, json_encode([
            'idioms' => [
                ['idiom' => '山水云天', 'images' => ['a/1.svg', 'a/2.svg', 'a/3.svg', 'a/4.svg']],
                ['idiom' => '云天山水', 'images' => ['b/1.svg', 'b/2.svg', 'b/3.svg', 'b/4.svg']],
            ],
        ], JSON_UNESCAPED_UNICODE));

        $doc = (new MaterialGenerator())->generate([
            'input' => $tmp,
            'secret' => self::SECRET,
            'copies' => '1',
            'distractors' => '3',
        ]);
        foreach ($doc['items'] as $item) {
            self::assertCount(4, $item['tiles']);
            self::assertCount(4, array_unique(array_column($item['tiles'], 'tileId')));
        }

        @unlink($tmp);
    }
}
