<?php

declare(strict_types=1);

/**
 * 成语点选验证码配置（由 CaptchaServiceProvider 自动合并，可通过 vendor:publish 发布到 config/captcha.php）。
 * 切勿把 CAPTCHA_SECRET 写进任何返回值或日志。
 */
return [
    // HMAC-SHA256 密钥，必须不少于 32 字节，与素材生成时的密钥一致。
    'secret' => env('CAPTCHA_SECRET'),

    // 素材清单 materials.json 绝对路径（含 expectedHash，必须放在 Web 根目录之外）。
    'materials_path' => env('CAPTCHA_MATERIALS_PATH', storage_path('app/captcha/materials.json')),

    // 挑战有效期（秒）。
    'ttl' => (int) env('CAPTCHA_TTL', 300),

    // 单挑战最大错误次数。
    'max_attempts' => (int) env('CAPTCHA_MAX_ATTEMPTS', 5),

    // 已领取/已消费挑战状态保留时长（秒），默认 30 天。
    'claim_ttl' => (int) env('CAPTCHA_CLAIM_TTL', 2592000),

    // 短信验证码有效期（秒）。
    'sms_code_ttl' => (int) env('CAPTCHA_SMS_CODE_TTL', 300),

    // 同一手机号发送间隔（秒）。
    'sms_cooldown' => (int) env('CAPTCHA_SMS_COOLDOWN', 60),

    // 缓存键前缀。
    'cache_prefix' => env('CAPTCHA_CACHE_PREFIX', 'captcha.idiom'),

    // 是否自动注册包路由（默认开启，URL 为 /api/captcha/idiom 与 /api/captcha/idiom/verify-send）。
    'routes_enabled' => (bool) env('CAPTCHA_ROUTES_ENABLED', true),

    // 路由 URL 前缀（不含首尾斜杠）。
    'route_prefix' => env('CAPTCHA_ROUTE_PREFIX', 'api'),

    // 路由额外中间件（throttle 已单独配置；如需 Laravel api 分组可自行改为 ['api']）。
    'route_middleware' => [],

    // Laravel throttle 参数：领取 30 次/分钟/IP，校验 20 次/分钟/IP。
    'throttle_issue' => env('CAPTCHA_THROTTLE_ISSUE', '30,1'),
    'throttle_verify' => env('CAPTCHA_THROTTLE_VERIFY', '20,1'),
];
