<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** 只做 HTTP 映射；所有判定都在 IdiomCaptchaService。密钥等配置非法时按契约返回 503 CAPTCHA_UNAVAILABLE。 */
final class CaptchaController extends Controller
{
    public function issue(): JsonResponse
    {
        try {
            $result = app(IdiomCaptchaService::class)->issue();
        } catch (\InvalidArgumentException) {
            $result = VerificationResult::fail(VerificationResult::CAPTCHA_UNAVAILABLE);
        }

        return response()->json($result->toArray(), $result->httpStatus);
    }

    public function verifySend(Request $request): JsonResponse
    {
        $input = $request->input();
        try {
            $result = app(IdiomCaptchaService::class)->submit(is_array($input) ? $input : []);
        } catch (\InvalidArgumentException) {
            $result = VerificationResult::fail(VerificationResult::CAPTCHA_UNAVAILABLE);
        }

        return response()->json($result->toArray(), $result->httpStatus);
    }
}
