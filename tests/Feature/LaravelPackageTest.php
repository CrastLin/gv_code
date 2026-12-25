<?php

declare(strict_types=1);

namespace Crastlin\GvCode\Tests\Feature;

use Crastlin\GvCode\CaptchaConfig;
use Crastlin\GvCode\CaptchaServiceProvider;
use Crastlin\GvCode\IdiomCaptchaService;
use Crastlin\GvCode\SmsSender;
use Orchestra\Testbench\TestCase;

final class LaravelPackageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['cache']->flush();
    }

    protected function getPackageProviders($app): array
    {
        return [CaptchaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'file');
        $app['config']->set('captcha.secret', 'test-only-secret-do-not-use-in-production');
        $app['config']->set('captcha.materials_path', __DIR__ . '/../Fixtures/materials.test.json');
        $app['config']->set('captcha.sms_cooldown', 60);
    }

    /** 与测试夹具的图片命名规则一致的“正确顺序”提取（测试专用）。 */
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
        throw new \RuntimeException('未找到答案图块组');
    }

    public function testContainerBindingsAndConfigMerge(): void
    {
        $this->assertInstanceOf(IdiomCaptchaService::class, $this->app->make(IdiomCaptchaService::class));
        $this->assertInstanceOf(CaptchaConfig::class, $this->app->make(CaptchaConfig::class));
    }

    public function testHttpIssueVerifyAndReplayOverLaravelRoutes(): void
    {
        $sender = new class implements SmsSender {
            public int $count = 0;
            public function send(string $phone, string $code): array
            {
                $this->count++;
                return ['status' => 'sent', 'provider' => 'fake'];
            }
        };
        $this->app->instance(SmsSender::class, $sender);

        $response = $this->getJson('/api/captcha/idiom');
        $response->assertOk()->assertJsonStructure(['code', 'message', 'data' => ['challengeId', 'nonce', 'prompt', 'tiles', 'selectCount', 'ttl', 'maxAttempts']]);
        $challenge = $response->json('data');
        $this->assertStringNotContainsString('expectedHash', $response->getContent());

        $wrong = array_reverse($this->answerOf($challenge));
        $this->postJson('/api/captcha/idiom/verify-send', [
            'challengeId' => $challenge['challengeId'],
            'nonce' => $challenge['nonce'],
            'selectedTileIds' => $wrong,
            'phone' => '13800138000',
        ])->assertStatus(400)->assertJsonPath('code', 'CAPTCHA_WRONG_ORDER')->assertJsonPath('data.action', 'retry');
        $this->assertSame(0, $sender->count);

        $this->postJson('/api/captcha/idiom/verify-send', [
            'challengeId' => $challenge['challengeId'],
            'nonce' => $challenge['nonce'],
            'selectedTileIds' => $this->answerOf($challenge),
            'phone' => '13800138000',
        ])->assertOk()->assertJsonPath('code', 0)->assertJsonPath('data.verified', true)->assertJsonPath('data.sms.status', 'sent');
        $this->assertSame(1, $sender->count);

        $this->postJson('/api/captcha/idiom/verify-send', [
            'challengeId' => $challenge['challengeId'],
            'nonce' => $challenge['nonce'],
            'selectedTileIds' => $this->answerOf($challenge),
        ])->assertStatus(409)->assertJsonPath('code', 'CHALLENGE_CONSUMED');
        $this->assertSame(1, $sender->count);

        $this->postJson('/api/captcha/idiom/verify-send', [])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_PARAMS');
    }

    public function testThrottleReturns429(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $status = $this->getJson('/api/captcha/idiom')->getStatusCode();
            $this->assertNotSame(429, $status, "第 " . ($i + 1) . " 次请求不应被限流");
        }
        $this->getJson('/api/captcha/idiom')->assertStatus(429);
    }

    public function testMissingSecretReturns503Envelope(): void
    {
        $this->app['config']->set('captcha.secret', '');
        // CaptchaConfig 尚未被解析过（每个测试全新 app），此处应走控制器兜底。
        $this->getJson('/api/captcha/idiom')
            ->assertStatus(503)
            ->assertJsonPath('code', 'CAPTCHA_UNAVAILABLE')
            ->assertJsonPath('data.action', 'none');
    }

    public function testArtisanCommandGeneratesMaterials(): void
    {
        $output = sys_get_temp_dir() . '/gv-code-artisan-' . uniqid() . '/materials.json';
        $this->artisan('captcha:generate-materials', [
            '--input' => __DIR__ . '/../../resources/materials/idioms.sample.json',
            '--output' => $output,
            '--copies' => 2,
            '--distractors' => 2,
            '--force' => true,
        ])->assertExitCode(0);

        $doc = json_decode((string) file_get_contents($output), true);
        $this->assertCount(16, $doc['items']);
        $this->assertSame(6, count($doc['items'][0]['tiles']));
        @unlink($output);
    }
}
