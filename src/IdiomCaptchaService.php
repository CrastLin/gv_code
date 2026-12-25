<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

use Illuminate\Contracts\Cache\LockTimeoutException;

/** 领取挑战与“校验通过后发送短信”的编排层；控制器只做 HTTP 映射。 */
final class IdiomCaptchaService
{
    private const CHALLENGE_ID = '/^[A-Za-z0-9_-]{1,64}$/';
    private const TILE_ID = '/^[A-Za-z0-9_-]{1,32}$/';
    private const NONCE = '/^[0-9a-f]{32}$/';
    private const HEX_64 = '/^[0-9a-f]{64}$/';
    private const PHONE = '/^\+?[0-9]{6,20}$/';

    /** @var callable(): int */
    private $clock;

    public function __construct(
        private readonly CaptchaConfig $config,
        private readonly MaterialRepository $materials,
        private readonly ChallengeStore $challenges,
        private readonly CaptchaVerifier $verifier,
        private readonly SmsSender $smsSender,
        private readonly SmsCodeStore $smsCodes,
        ?callable $clock = null,
    ) {
        $this->clock = $clock ?? static fn () => time();
    }

    public function issue(): VerificationResult
    {
        try {
            $materials = $this->materials->all();
        } catch (\RuntimeException) {
            return VerificationResult::fail(VerificationResult::CAPTCHA_UNAVAILABLE);
        }
        if ($materials === []) {
            return VerificationResult::fail(VerificationResult::CAPTCHA_POOL_EXHAUSTED);
        }

        $now = ($this->clock)();
        foreach ($this->shuffledIds(array_keys($materials)) as $challengeId) {
            $material = $materials[$challengeId];
            $state = new ChallengeState($challengeId, $material->nonce, $now, $now + $this->config->ttl);
            if ($this->challenges->claim($state)) {
                $data = $material->toPublicArray();
                $data['ttl'] = $this->config->ttl;
                $data['maxAttempts'] = $this->config->maxAttempts;

                return VerificationResult::ok($data);
            }
        }

        return VerificationResult::fail(VerificationResult::CAPTCHA_POOL_EXHAUSTED);
    }

    /** @param array<mixed, mixed> $input 原始请求体（控制器与示例路由共用同一套参数提取） */
    public function submit(array $input): VerificationResult
    {
        $tileIds = $input['selectedTileIds'] ?? [];

        return $this->verifyAndSend(
            self::requestString($input, 'challengeId') ?? '',
            self::requestString($input, 'nonce') ?? '',
            is_array($tileIds) ? array_values($tileIds) : [],
            self::requestString($input, 'clientHash'),
            self::requestString($input, 'phone'),
        );
    }

    /**
     * @param array<mixed, mixed> $orderedTileIds
     */
    public function verifyAndSend(string $challengeId, string $nonce, array $orderedTileIds, ?string $clientHash = null, ?string $phone = null): VerificationResult
    {
        $invalid = $this->validate($challengeId, $nonce, $orderedTileIds, $clientHash, $phone);
        if ($invalid !== null) {
            return $invalid;
        }
        $phone = ($phone === null || $phone === '') ? null : $phone;

        try {
            $result = $this->verifier->verify($challengeId, $nonce, $orderedTileIds);
        } catch (LockTimeoutException|\RuntimeException) {
            return VerificationResult::fail(VerificationResult::CAPTCHA_UNAVAILABLE);
        }
        if (!$result->success) {
            return $result;
        }
        if ($phone === null) {
            return VerificationResult::ok(['verified' => true, 'sms' => ['status' => 'skipped', 'provider' => '']]);
        }

        try {
            if (!$this->smsCodes->canSend($phone)) {
                return VerificationResult::fail(VerificationResult::SMS_COOLDOWN, ['retryAfter' => $this->config->smsCooldown]);
            }
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $this->smsCodes->saveCode($phone, $code, $this->config->smsCodeTtl);
            $meta = $this->smsSender->send($phone, $code);
        } catch (\Throwable) {
            // 短信渠道属于外部依赖：任何异常都转成统一错误码，避免把渠道细节返回给前端。
            return VerificationResult::fail(VerificationResult::SMS_SEND_FAILED);
        }

        return VerificationResult::ok(['verified' => true, 'sms' => [
            'status' => is_string($meta['status'] ?? null) ? $meta['status'] : 'sent',
            'provider' => is_string($meta['provider'] ?? null) ? $meta['provider'] : '',
        ]]);
    }

    /** @param list<string> $ids */
    private function shuffledIds(array $ids): array
    {
        for ($i = count($ids) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }

        return array_values($ids);
    }

    /**
     * @param array<mixed, mixed> $input
     *
     * 数字等标量转为字符串后照常校验；数组和对象无法转换，返回永远不合法的占位值，
     * 避免类型错误被当成“未提供”而静默跳过手机号等字段。
     */
    private static function requestString(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;
        if ($value === null) {
            return null;
        }

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : "\0";
    }

    /** @param array<mixed, mixed> $orderedTileIds */
    private function validate(string $challengeId, string $nonce, array $orderedTileIds, ?string $clientHash, ?string $phone): ?VerificationResult
    {
        $errors = [];
        if (preg_match(self::CHALLENGE_ID, $challengeId) !== 1) {
            $errors['challengeId'] = 'invalid';
        }
        if (preg_match(self::NONCE, $nonce) !== 1) {
            $errors['nonce'] = 'invalid';
        }
        $count = count($orderedTileIds);
        if ($count < 1 || $count > 9 || array_filter($orderedTileIds, static fn ($id): bool => !is_string($id) || preg_match(self::TILE_ID, $id) !== 1) !== []) {
            $errors['selectedTileIds'] = 'invalid';
        }
        if ($clientHash !== null && preg_match(self::HEX_64, $clientHash) !== 1) {
            $errors['clientHash'] = 'invalid';
        }
        if ($phone !== null && $phone !== '' && preg_match(self::PHONE, $phone) !== 1) {
            $errors['phone'] = 'invalid';
        }

        return $errors === [] ? null : VerificationResult::fail(VerificationResult::INVALID_PARAMS, ['errors' => $errors]);
    }
}
