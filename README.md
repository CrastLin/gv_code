# gv_code — 成语点选行为图形验证码（Laravel 后端包）

`crastlin/gv-code` 是成语点选图形验证码的 Laravel 后端实现：用户按成语顺序依次点选汉字图片，后端用 `HMAC-SHA256` 重算 hash 并与生成素材时保存的 `expectedHash` 做常量时间比对，验证通过后才触发短信发送。

- 命名空间：`Crastlin\GvCode\`
- 适配版本：PHP `^8.2`，Laravel `11.x / 12.x`（已在真实 **Laravel 12.x** 项目及 Orchestra Testbench 10 + Laravel 12.78 上实测通过）
- 前端配套包：[`CrastLin/gv_code_front`](https://github.com/CrastLin/gv_code_front)（Vue 2.x npm 包 `gv-code-front`）
- 接口与 hash 契约：[`docs/CONTRACT.md`](docs/CONTRACT.md)

## 特性

- 自动发现 `CaptchaServiceProvider`，开箱自动绑定全部服务、注册路由（默认 `/api/captcha/idiom` 与 `/api/captcha/idiom/verify-send`）
- 防重放一次性消费、`nonce` 防篡改、尝试次数上限（默认 5 次）、挑战 TTL、手机号冷却、接口 `throttle` 限流
- 判定过程在缓存原子锁内执行，支持 `file` / `redis` / `database` 等实现 `LockProvider` 的缓存驱动（多节点请使用共享缓存驱动）
- `SmsSender` 接口解耦短信渠道，默认 `NullSmsSender` 桩实现（不发送真实短信、不产生费用）；提前绑定不会被包默认绑定覆盖
- 同时提供 **Artisan 命令** `captcha:generate-materials` 与 **Composer bin 脚本** `vendor/bin/generate-materials` 生成素材清单
- 统一响应包 `{ code, message, data }` 与 12 种业务错误码，错误提示不泄露 `expectedHash`、正确顺序或密钥

## 1. 安装

已通过 Packagist 发布，直接在 Laravel 项目中执行（`v1.1.0` 起附带 300 常用成语题库与干扰字同字保护）：

```bash
composer require crastlin/gv-code:^1.1
```

若希望直接从 GitHub 源码安装或跟踪开发分支，也可以额外声明 VCS 源（在你的 Laravel 项目 `composer.json` 中加入 `repositories`）：

```bash
composer config repositories.gv-code vcs https://github.com/CrastLin/gv_code.git
composer require crastlin/gv-code
```

Laravel 包自动发现会自动注册 `Crastlin\GvCode\CaptchaServiceProvider`。

## 2. 配置密钥与缓存

在 `.env` 中配置不少于 32 字节的密钥（必须与生成素材时的密钥一致）：

```dotenv
CAPTCHA_SECRET=请用随机字符串替换至少32字节
# 缓存驱动需支持原子锁（file / redis / database / memcached 均可，勿用 array）
CACHE_STORE=file
```

生成强随机密钥：

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

可选：发布配置文件到 `config/captcha.php` 自定义参数：

```bash
php artisan vendor:publish --tag=captcha-config
```

主要配置项（`config/captcha.php`）：

| 键 | 默认值 | 说明 |
| --- | --- | --- |
| `secret` | `env('CAPTCHA_SECRET')` | HMAC 密钥，少于 32 字节时接口返回 503 `CAPTCHA_UNAVAILABLE` |
| `materials_path` | `storage/app/captcha/materials.json` | 素材清单绝对路径（必须在 Web 根目录之外） |
| `ttl` | `300` | 挑战有效期（秒） |
| `max_attempts` | `5` | 最大错误次数 |
| `claim_ttl` | `2592000` | 挑战状态保留时间（秒） |
| `sms_code_ttl` | `300` | 短信验证码缓存有效期（秒） |
| `sms_cooldown` | `60` | 同手机号发送间隔（秒） |
| `cache_prefix` | `captcha.idiom` | 缓存键前缀 |
| `routes_enabled` | `true` | 是否自动注册包路由 |
| `route_prefix` | `api` | 路由前缀 |
| `route_middleware` | `[]` | 附加中间件（如需 `api` 分组可自行设置） |
| `throttle_issue` / `throttle_verify` | `30,1` / `20,1` | Laravel `throttle` 参数（次,分钟） |

## 3. 生成素材与准备图片

图片由前端静态资源提供（`image` 为以 `/` 开头的站点路径）。题库 JSON 格式：

```json
{
  "idioms": [
    { "idiom": "画蛇添足", "images": ["hua-she-tian-zu/1-hua.svg", "hua-she-tian-zu/2-she.svg", "hua-she-tian-zu/3-tian.svg", "hua-she-tian-zu/4-zu.svg"] }
  ]
}
```

**快速本地联调（使用包内占位图与题库，仅供测试）：**

包内提供两套题库与配套的 1200 个占位 SVG 字图（浅色纸底 + 多墨色/多字体变化）：

- `idioms.sample.json`：8 个示例成语（32 个字图）。
- `idioms.common.json`：**300 个常用四字成语**（693 个不重复汉字、1200 个字图），适合较大池子与演示环境。

```bash
php artisan vendor:publish --tag=captcha-assets     # 发布占位 SVG 字图到 public/idioms（含 300 成语全套字图）
php artisan vendor:publish --tag=captcha-materials  # 发布样例题库与 300 常用成语题库到 storage/app/captcha/

# 使用 300 常用成语库生成素材（每条成语 10 份副本，共 3000 条挑战；每条 4 个答案字 + 2 个干扰字）
php artisan captcha:generate-materials \
  --input=storage/app/captcha/idioms.common.json \
  --copies=10 --distractors=2 --force
```

**干扰项同字保护：** 校验按 `tileId` 精确比对。生成素材时 `MaterialGenerator` 会自动从干扰池中剔除与目标成语**含相同汉字**的图块，并保证同一题目的干扰字互不重复，避免用户点了视觉同字的干扰项却判错。若自定义题库很小、可用汉字不足，`distractors` 会相应减少（答案字数量不受影响）。

**用 `make-placeholders.js` 自行生成占位字图：**

```bash
# 默认生成 idioms.sample.json 对应的字图到 resources/assets/idioms
node vendor/crastlin/gv-code/resources/materials/make-placeholders.js

# 指定题库与输出目录（--out 指向包含各成语子目录的 idioms 根目录）
node vendor/crastlin/gv-code/resources/materials/make-placeholders.js \
  --input=/path/to/idioms.json \
  --out=/path/to/public/idioms
```

> 生产环境请使用自己的手写/加扰字图与足量成语题库，将图片放到 `public/idioms/...` 对应位置（或用 `--image-base-url` 指定前缀）。占位 SVG 文本图可被 OCR 识别，不可直接用于生产。

**使用自己的题库与路径：**

```bash
php artisan captcha:generate-materials \
  --input=/path/to/idioms.json \
  --output=/abs/path/storage/app/captcha/materials.json \
  --copies=10 --distractors=2 --force
```

也可在任意项目根目录使用 Composer bin（读取环境变量 `CAPTCHA_SECRET`）：

```bash
CAPTCHA_SECRET='你的密钥' php vendor/bin/generate-materials \
  --input idioms.json \
  --output storage/app/captcha/materials.json \
  --copies 10 --distractors 2 --force
```

`--distractors` 支持 `0–5`；`--copies` 支持 `1–100`。素材清单含 `expectedHash`，CLI 默认拒绝写入 `public` 等 Web 根目录路径（`--allow-web-root` 可强制覆盖，极不推荐）。重新生成后建议执行 `php artisan cache:clear` 清理旧挑战状态。

## 4. 接口说明

默认自动注册（无需手动修改 `routes/api.php`）：

- `GET /api/captcha/idiom` — 领取一个未使用过的挑战（消耗一条素材，非幂等）
- `POST /api/captcha/idiom/verify-send` — 校验点选顺序，通过后发送短信验证码

限流触发时 Laravel `throttle` 默认返回 HTTP 429，前端 `gv-code-front` 适配器已兼容识别为 `RATE_LIMITED`（`action=wait`）。

## 5. 接入真实短信与自定义存储

在 `App\Providers\AppServiceProvider::register()` 中绑定实现即可（包默认绑定带有 `bound()` 守卫，不会覆盖业务方提前注册的绑定）：

```php
use Crastlin\GvCode\SmsSender;
use Crastlin\GvCode\ChallengeStore;

$this->app->singleton(SmsSender::class, fn () => new AliyunSmsSender(/* 参数 */));
// $this->app->singleton(ChallengeStore::class, fn ($app) => ...);
```

`SmsSender::send(string $phone, string $code): array` 返回数组可包含 `status` 与 `provider`（如 `['status' => 'sent', 'provider' => 'aliyun']`）；抛出异常会被转换为 503 `SMS_SEND_FAILED` 且不会向前端泄露渠道细节。短信验证码写入缓存键 `{cache_prefix}.sms.code.{phone}`。

## 6. 本地开发与测试

```bash
composer install
./vendor/bin/phpunit
```

测试覆盖 hash 向量一致性、配置校验、防重放、错序计数耗尽、nonce 不匹配、过期、短信冷却与发送异常、非法参数拦截、素材池耗尽，以及基于 Orchestra Testbench 的真实 Laravel 路由 HTTP 测试（含容器绑定、限流 429、缺失密钥 503、Artisan 命令）。

## License

MIT
