<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 短信验证码及其发送冷却的存储抽象。 */
interface SmsCodeStore
{
    /** 同一手机号在冷却期内返回 false，否则标记冷却并返回 true（检查与标记必须原子）。 */
    public function canSend(string $phone): bool;

    public function saveCode(string $phone, string $code, int $ttlSeconds): void;
}
