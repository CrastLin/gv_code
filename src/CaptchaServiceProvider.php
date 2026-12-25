<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

use Crastlin\GvCode\Console\GenerateMaterialsCommand;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Laravel 自动发现服务提供者：绑定核心服务、合并/发布配置、注册路由与素材生成命令。 */
final class CaptchaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/captcha.php', 'captcha');

        $this->app->singleton(CaptchaConfig::class, static fn ($app): CaptchaConfig => CaptchaConfig::fromArray($app->make('config')->get('captcha', [])));
        $this->app->singleton(MaterialRepository::class, static fn ($app): MaterialRepository => new MaterialRepository($app->make(CaptchaConfig::class)->materialsPath));
        if (! $this->app->bound(ChallengeStore::class)) {
            $this->app->singleton(ChallengeStore::class, static fn ($app): ChallengeStore => new LaravelCacheChallengeStore(
                $app->make(CacheRepository::class),
                $app->make(CaptchaConfig::class)->cachePrefix,
                $app->make(CaptchaConfig::class)->claimTtl,
            ));
        }
        if (! $this->app->bound(SmsSender::class)) {
            $this->app->singleton(SmsSender::class, static fn (): SmsSender => new NullSmsSender());
        }
        if (! $this->app->bound(SmsCodeStore::class)) {
            $this->app->singleton(SmsCodeStore::class, static fn ($app): SmsCodeStore => new LaravelCacheSmsCodeStore(
                $app->make(CacheRepository::class),
                $app->make(CaptchaConfig::class)->cachePrefix,
                $app->make(CaptchaConfig::class)->smsCooldown,
            ));
        }
        $this->app->singleton(CaptchaVerifier::class, static fn ($app): CaptchaVerifier => new CaptchaVerifier(
            $app->make(ChallengeStore::class),
            $app->make(MaterialRepository::class),
            new CanonicalHasher($app->make(CaptchaConfig::class)->secret),
            $app->make(CaptchaConfig::class),
        ));
        $this->app->singleton(IdiomCaptchaService::class, static fn ($app): IdiomCaptchaService => new IdiomCaptchaService(
            $app->make(CaptchaConfig::class),
            $app->make(MaterialRepository::class),
            $app->make(ChallengeStore::class),
            $app->make(CaptchaVerifier::class),
            $app->make(SmsSender::class),
            $app->make(SmsCodeStore::class),
        ));
    }

    public function boot(): void
    {
        if (config('captcha.routes_enabled', true)) {
            Route::prefix((string) config('captcha.route_prefix', 'api'))
                ->middleware(config('captcha.route_middleware', []))
                ->group(__DIR__ . '/../routes/captcha.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateMaterialsCommand::class]);

            $this->publishes([
                __DIR__ . '/../config/captcha.php' => config_path('captcha.php'),
            ], 'captcha-config');

            $this->publishes([
                __DIR__ . '/../resources/assets/idioms' => public_path('idioms'),
            ], 'captcha-assets');

            $this->publishes([
                __DIR__ . '/../resources/materials/idioms.sample.json' => storage_path('app/captcha/idioms.sample.json'),
                __DIR__ . '/../resources/materials/idioms.common.json' => storage_path('app/captcha/idioms.common.json'),
            ], 'captcha-materials');
        }
    }
}
