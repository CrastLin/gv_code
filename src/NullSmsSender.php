<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 默认桩：不发送真实短信，不产生费用；用于联调与测试。 */
final class NullSmsSender implements SmsSender
{
    public function send(string $phone, string $code): array
    {
        return ['status' => 'stubbed', 'provider' => 'null'];
    }
}
