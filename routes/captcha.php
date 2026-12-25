<?php

declare(strict_types=1);

use Crastlin\GvCode\CaptchaController;
use Illuminate\Support\Facades\Route;

Route::get('/captcha/idiom', [CaptchaController::class, 'issue'])
    ->middleware('throttle:' . config('captcha.throttle_issue', '30,1'))
    ->name('captcha.idiom.issue');

Route::post('/captcha/idiom/verify-send', [CaptchaController::class, 'verifySend'])
    ->middleware('throttle:' . config('captcha.throttle_verify', '20,1'))
    ->name('captcha.idiom.verify-send');
