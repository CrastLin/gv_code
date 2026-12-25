<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 验证通过后才被调用的短信发送抽象；真实实现由接入方提供。 */
interface SmsSender
{
    /** @return array{status: string, provider: string, message_id?: string} */
    public function send(string $phone, string $code): array;
}
