<?php

declare(strict_types=1);

namespace Crastlin\GvCode\Console;

use Crastlin\GvCode\MaterialGenerator;
use Illuminate\Console\Command;

final class GenerateMaterialsCommand extends Command
{
    protected $signature = 'captcha:generate-materials
        {--input= : 题库 JSON 路径，默认 storage/app/captcha/idioms.json}
        {--output= : 输出 materials.json 路径，默认 captcha.materials_path}
        {--copies=1 : 每个成语生成份数（1-100）}
        {--distractors=2 : 干扰图块数（0-5）}
        {--image-base-url=/idioms : 图片 URL 前缀}
        {--secret-env=CAPTCHA_SECRET : 密钥环境变量名}
        {--secret= : 直接指定密钥（默认优先读取 captcha.secret 配置）}
        {--force : 覆盖已存在的输出文件}
        {--allow-web-root : 允许输出到 Web 根目录（不推荐）}';

    protected $description = '生成成语点选验证码素材清单 materials.json（输出必须位于 Web 根目录之外）';

    public function handle(MaterialGenerator $generator): int
    {
        $input = $this->option('input') ?: storage_path('app/captcha/idioms.json');
        $output = $this->option('output') ?: (string) config('captcha.materials_path');
        $secret = $this->option('secret');
        if (!is_string($secret) || $secret === '') {
            $configSecret = config('captcha.secret');
            $secret = is_string($configSecret) && $configSecret !== '' ? $configSecret : null;
        }

        $options = [
            'input' => (string) $input,
            'copies' => $this->option('copies'),
            'distractors' => $this->option('distractors'),
            'image-base-url' => (string) $this->option('image-base-url'),
            'secret-env' => (string) $this->option('secret-env'),
        ];
        if ($secret !== null) {
            $options['secret'] = $secret;
        }

        try {
            $document = $generator->generate($options);
            $generator->write(
                (string) $output,
                $document,
                (bool) $this->option('force'),
                (bool) $this->option('allow-web-root'),
            );
        } catch (\Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('已写入 %s（%d 条挑战，%d 个成语）', $output, count($document['items']), $document['idiomCount']));

        return self::SUCCESS;
    }
}
