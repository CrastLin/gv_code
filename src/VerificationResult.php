<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 控制器直接输出给前端的统一结果；错误码、HTTP 状态与前端动作见契约第 6 节。 */
final class VerificationResult
{
    public const CHALLENGE_NOT_FOUND = 'CHALLENGE_NOT_FOUND';
    public const CHALLENGE_EXPIRED = 'CHALLENGE_EXPIRED';
    public const CHALLENGE_CONSUMED = 'CHALLENGE_CONSUMED';
    public const TOO_MANY_ATTEMPTS = 'TOO_MANY_ATTEMPTS';
    public const NONCE_MISMATCH = 'NONCE_MISMATCH';
    public const CAPTCHA_WRONG_ORDER = 'CAPTCHA_WRONG_ORDER';
    public const INVALID_PARAMS = 'INVALID_PARAMS';
    public const RATE_LIMITED = 'RATE_LIMITED';
    public const SMS_COOLDOWN = 'SMS_COOLDOWN';
    public const SMS_SEND_FAILED = 'SMS_SEND_FAILED';
    public const CAPTCHA_POOL_EXHAUSTED = 'CAPTCHA_POOL_EXHAUSTED';
    public const CAPTCHA_UNAVAILABLE = 'CAPTCHA_UNAVAILABLE';

    /** code => [HTTP 状态, 面向用户的模糊提示, 前端动作] */
    private const CATALOG = [
        self::INVALID_PARAMS => [422, '参数不合法', 'none'],
        self::CHALLENGE_NOT_FOUND => [404, '验证已失效，请重新验证', 'reload'],
        self::CHALLENGE_EXPIRED => [410, '验证已过期，请重新验证', 'reload'],
        self::CHALLENGE_CONSUMED => [409, '该验证已被使用，请重新验证', 'reload'],
        self::TOO_MANY_ATTEMPTS => [429, '错误次数过多，请重新验证', 'reload'],
        self::NONCE_MISMATCH => [409, '验证信息不一致，请重新验证', 'reload'],
        self::CAPTCHA_WRONG_ORDER => [400, '顺序不正确，请按成语顺序重新点选', 'retry'],
        self::RATE_LIMITED => [429, '操作过于频繁，请稍后再试', 'wait'],
        self::SMS_COOLDOWN => [429, '验证码发送过于频繁，请稍后再试', 'wait'],
        self::SMS_SEND_FAILED => [503, '短信发送失败，请重新验证', 'reload'],
        self::CAPTCHA_POOL_EXHAUSTED => [503, '验证服务繁忙，请稍后再试', 'none'],
        self::CAPTCHA_UNAVAILABLE => [503, '验证服务暂时不可用，请稍后再试', 'none'],
    ];

    public function __construct(
        public readonly bool $success,
        public readonly string|int $code,
        public readonly int $httpStatus,
        public readonly string $message,
        public readonly array $data = [],
    ) {
    }

    public static function ok(array $data = []): self
    {
        return new self(true, 0, 200, 'ok', $data);
    }

    /** @param array<string, mixed> $data 追加到错误数据的字段，例如 attemptsRemaining、retryAfter */
    public static function fail(string $code, array $data = []): self
    {
        [$status, $message, $action] = self::CATALOG[$code];

        return new self(false, $code, $status, $message, ['action' => $action] + $data);
    }

    public function toArray(): array
    {
        return ['code' => $this->code, 'message' => $this->message, 'data' => $this->data];
    }
}
