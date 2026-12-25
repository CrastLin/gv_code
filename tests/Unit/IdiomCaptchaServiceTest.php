<?php

declare(strict_types=1);

namespace Crastlin\GvCode\Tests\Unit;

use Crastlin\GvCode\ArrayChallengeStore;
use Crastlin\GvCode\ArraySmsCodeStore;
use Crastlin\GvCode\CanonicalHasher;
use Crastlin\GvCode\CaptchaConfig;
use Crastlin\GvCode\CaptchaVerifier;
use Crastlin\GvCode\ChallengeState;
use Crastlin\GvCode\IdiomCaptchaService;
use Crastlin\GvCode\MaterialGenerator;
use Crastlin\GvCode\MaterialRepository;
use Crastlin\GvCode\NullSmsSender;
use Crastlin\GvCode\SmsSender;
use Crastlin\GvCode\VerificationResult;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

const TEST_SECRET = 'test-only-secret-do-not-use-in-production';

final class SpySmsSender implements SmsSender
{
    /** @var list<array{phone: string, code: string}> */
    public array $calls = [];

    public ?Throwable $failure = null;

    public function send(string $phone, string $code): array
    {
        $this->calls[] = ['phone' => $phone, 'code' => $code];
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return ['status' => 'sent', 'provider' => 'spy'];
    }
}

final class IdiomCaptchaServiceTest extends TestCase
{
    private const PHONE = '13800138000';
    private int $now = 1_700_000_000;

    private function fixturePath(): string
    {
        return __DIR__ . '/../Fixtures/materials.test.json';
    }

    /** @return array{0: IdiomCaptchaService, 1: ArrayChallengeStore, 2: SpySmsSender, 3: ArraySmsCodeStore} */
    private function build(?MaterialRepository $materials = null, ?int $claimTtl = null): array
    {
        $clock = fn (): int => $this->now;
        $config = new CaptchaConfig(TEST_SECRET, $this->fixturePath(), claimTtl: $claimTtl ?? 2592000);
        $repository = $materials ?? new MaterialRepository($this->fixturePath());
        $challenges = new ArrayChallengeStore($config->claimTtl, $clock);
        $sender = new SpySmsSender();
        $smsCodes = new ArraySmsCodeStore($config->smsCooldown, $clock);
        $verifier = new CaptchaVerifier($challenges, $repository, new CanonicalHasher($config->secret), $config, $clock);
        $service = new IdiomCaptchaService($config, $repository, $challenges, $verifier, $sender, $smsCodes, $clock);

        return [$service, $challenges, $sender, $smsCodes];
    }

    private function issue(IdiomCaptchaService $service): array
    {
        $result = $service->issue();
        $this->assertTrue($result->success, '领取挑战应成功，实际 ' . $result->code);

        return $result->data;
    }

    private function answerOf(array $challenge): array
    {
        $groups = [];
        foreach ($challenge['tiles'] as $tile) {
            $slash = strrpos($tile['image'], '/');
            $groups[substr($tile['image'], 0, $slash)][] = ['file' => (int) substr($tile['image'], $slash + 1), 'tileId' => $tile['tileId']];
        }
        foreach ($groups as $tiles) {
            if (count($tiles) === $challenge['selectCount']) {
                usort($tiles, static fn (array $a, array $b): int => $a['file'] <=> $b['file']);

                return array_column($tiles, 'tileId');
            }
        }
        throw new RuntimeException('夹具中没有找到答案图块组');
    }

    private function verify(IdiomCaptchaService $service, array $challenge, array $tileIds, ?string $phone = self::PHONE, ?string $nonce = null): VerificationResult
    {
        return $service->verifyAndSend($challenge['challengeId'], $nonce ?? $challenge['nonce'], $tileIds, null, $phone);
    }

    public function testHasherMatchesCrossLanguageVectors(): void
    {
        $hasher = new CanonicalHasher(TEST_SECRET);
        $vectors = json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/hash-vectors.json'), true);
        foreach ($vectors['cases'] as $case) {
            $this->assertSame($case['canonical'], CanonicalHasher::canonical($case['challengeId'], $case['nonce'], $case['orderedTileIds']));
            $this->assertSame($case['expected'], $hasher->make($case['challengeId'], $case['nonce'], $case['orderedTileIds']));
        }
    }

    public function testConfigValidation(): void
    {
        $config = new CaptchaConfig(TEST_SECRET, $this->fixturePath());
        $this->assertSame(300, $config->ttl);
        $this->expectException(InvalidArgumentException::class);
        new CaptchaConfig('short', $this->fixturePath());
    }

    public function testIssueDoesNotLeakExpectedHashOrSecret(): void
    {
        [$service] = $this->build();
        $challenge = $this->issue($service);
        foreach (['challengeId', 'nonce', 'prompt', 'tiles', 'selectCount', 'ttl', 'maxAttempts'] as $field) {
            $this->assertArrayHasKey($field, $challenge);
        }
        $json = json_encode(VerificationResult::ok($challenge)->toArray());
        $this->assertStringNotContainsString('expectedHash', (string) $json);
        $this->assertStringNotContainsString(TEST_SECRET, (string) $json);
    }

    public function testCorrectOrderSendsSmsOnceAndReplayFails(): void
    {
        [$service, , $sender, $smsCodes] = $this->build();
        $challenge = $this->issue($service);
        $result = $this->verify($service, $challenge, $this->answerOf($challenge));
        $this->assertTrue($result->success);
        $this->assertSame('stubbed', (new NullSmsSender())->send(self::PHONE, '123456')['status']);
        $this->assertCount(1, $sender->calls);
        $this->assertSame($sender->calls[0]['code'], $smsCodes->getCode(self::PHONE));

        $replay = $this->verify($service, $challenge, $this->answerOf($challenge));
        $this->assertSame(VerificationResult::CHALLENGE_CONSUMED, $replay->code);
        $this->assertSame(409, $replay->httpStatus);
        $this->assertCount(1, $sender->calls);
    }

    public function testWrongOrderExhaustsAttempts(): void
    {
        [$service, , $sender] = $this->build();
        $challenge = $this->issue($service);
        $wrong = array_reverse($this->answerOf($challenge));
        foreach ([4, 3, 2, 1] as $remaining) {
            $result = $this->verify($service, $challenge, $wrong);
            $this->assertSame(VerificationResult::CAPTCHA_WRONG_ORDER, $result->code);
            $this->assertSame($remaining, $result->data['attemptsRemaining']);
        }
        $last = $this->verify($service, $challenge, $wrong);
        $this->assertSame(VerificationResult::TOO_MANY_ATTEMPTS, $last->code);
        $this->assertSame(VerificationResult::TOO_MANY_ATTEMPTS, $this->verify($service, $challenge, $this->answerOf($challenge))->code);
        $this->assertSame([], $sender->calls);
    }

    public function testNonceMismatchDoesNotConsumeAttempts(): void
    {
        [$service] = $this->build();
        $challenge = $this->issue($service);
        $mismatch = $this->verify($service, $challenge, $this->answerOf($challenge), nonce: strrev($challenge['nonce']));
        $this->assertSame(VerificationResult::NONCE_MISMATCH, $mismatch->code);
        $wrong = $this->verify($service, $challenge, array_reverse($this->answerOf($challenge)));
        $this->assertSame(4, $wrong->data['attemptsRemaining']);
    }

    public function testExpiredAndUnknownChallenge(): void
    {
        [$service, , $sender] = $this->build();
        $challenge = $this->issue($service);
        $this->now += 301;
        $this->assertSame(VerificationResult::CHALLENGE_EXPIRED, $this->verify($service, $challenge, $this->answerOf($challenge))->code);
        $this->assertSame(VerificationResult::CHALLENGE_NOT_FOUND, $service->verifyAndSend('ch_unknown', $challenge['nonce'], ['t_x'], null, self::PHONE)->code);
        $this->assertSame([], $sender->calls);
    }

    public function testSkippedSmsAndCooldownAndChannelFailure(): void
    {
        [$service, , $sender] = $this->build();
        $first = $this->issue($service);
        $skipped = $this->verify($service, $first, $this->answerOf($first), phone: null);
        $this->assertTrue($skipped->success);
        $this->assertSame('skipped', $skipped->data['sms']['status']);

        $second = $this->issue($service);
        $this->assertTrue($this->verify($service, $second, $this->answerOf($second))->success);
        $third = $this->issue($service);
        $cooldown = $this->verify($service, $third, $this->answerOf($third));
        $this->assertSame(VerificationResult::SMS_COOLDOWN, $cooldown->code);
        $this->assertSame(429, $cooldown->httpStatus);
        $this->assertCount(1, $sender->calls);

        $this->now += 61;
        $sender->failure = new RuntimeException('channel down');
        $fourth = $this->issue($service);
        $failed = $this->verify($service, $fourth, $this->answerOf($fourth));
        $this->assertSame(VerificationResult::SMS_SEND_FAILED, $failed->code);
        $this->assertStringNotContainsString('channel down', (string) json_encode($failed->toArray()));
    }

    public function testInvalidInputRejectedWithoutConsumingChallenge(): void
    {
        [$service] = $this->build();
        $challenge = $this->issue($service);
        $bad = $service->submit([
            'challengeId' => $challenge['challengeId'],
            'nonce' => $challenge['nonce'],
            'selectedTileIds' => $this->answerOf($challenge),
            'clientHash' => ['bad'],
            'phone' => 'abc',
        ]);
        $this->assertSame(VerificationResult::INVALID_PARAMS, $bad->code);
        $this->assertSame(['clientHash', 'phone'], array_keys($bad->data['errors']));
        $this->assertTrue($this->verify($service, $challenge, $this->answerOf($challenge))->success);

        $empty = $service->submit([]);
        $this->assertSame(VerificationResult::INVALID_PARAMS, $empty->code);
        $this->assertSame(422, $empty->httpStatus);
        $this->assertSame(['challengeId', 'nonce', 'selectedTileIds'], array_keys($empty->data['errors']));
    }

    public function testPoolExhaustedAndClaimTtlAndUnavailableMaterials(): void
    {
        [$service, $store] = $this->build(claimTtl: 10);
        $state = new ChallengeState('ch_a', str_repeat('a', 32), $this->now, $this->now + 300);
        $this->assertTrue($store->claim($state));
        $this->assertFalse($store->claim($state));
        $this->now += 11;
        $this->assertNull($store->find('ch_a'));

        $total = count(json_decode((string) file_get_contents($this->fixturePath()), true)['items']);
        $fresh = $this->build()[0];
        for ($i = 0; $i < $total; $i++) {
            $this->issue($fresh);
        }
        $this->assertSame(VerificationResult::CAPTCHA_POOL_EXHAUSTED, $fresh->issue()->code);

        $missing = $this->build(new MaterialRepository(__DIR__ . '/missing.json'))[0]->issue();
        $this->assertSame(VerificationResult::CAPTCHA_UNAVAILABLE, $missing->code);
    }

    public function testMaterialGeneratorProducesValidManifestAndProtectsWebRoot(): void
    {
        $generator = new MaterialGenerator();
        $tmpDir = sys_get_temp_dir() . '/gv-code-test-' . uniqid();
        $out = $tmpDir . '/materials.json';
        $doc = $generator->generate([
            'input' => __DIR__ . '/../../resources/materials/idioms.sample.json',
            'secret' => TEST_SECRET,
            'copies' => '2',
            'distractors' => '0',
        ]);
        $generator->write($out, $doc);
        $this->assertCount(16, $doc['items']);
        $this->assertFileExists($out);

        $repo = new MaterialRepository($out);
        $items = array_values($repo->all());
        $this->assertCount(16, $items);
        $hasher = new CanonicalHasher(TEST_SECRET);
        foreach ($doc['items'] as $item) {
            $this->assertSame(4, count($item['tiles']));
        }

        $this->expectException(InvalidArgumentException::class);
        $generator->write($tmpDir . '/public/materials.json', $doc);
    }
}
