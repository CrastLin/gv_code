<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 在挑战锁内按契约 5.2 的顺序判定，并负责尝试计数与一次性消费。 */
final class CaptchaVerifier
{
    public function __construct(
        private readonly ChallengeStore $challenges,
        private readonly MaterialRepository $materials,
        private readonly CanonicalHasher $hasher,
        private readonly CaptchaConfig $config,
        private $clock = null,
    ) {
        $this->clock = $clock ?? static fn () => time();
    }

    /** @param list<string> $orderedTileIds */
    public function verify(string $challengeId, string $nonce, array $orderedTileIds): VerificationResult
    {
        $now = ($this->clock)();

        return $this->challenges->update($challengeId, function (?ChallengeState $state) use ($challengeId, $nonce, $orderedTileIds, $now): array {
            if ($state === null) {
                return [null, VerificationResult::fail(VerificationResult::CHALLENGE_NOT_FOUND)];
            }
            if ($state->consumed) {
                $code = $state->consumedReason === ChallengeState::REASON_ATTEMPTS
                    ? VerificationResult::TOO_MANY_ATTEMPTS
                    : VerificationResult::CHALLENGE_CONSUMED;

                return [$state, VerificationResult::fail($code)];
            }
            if ($state->isExpired($now)) {
                return [$state, VerificationResult::fail(VerificationResult::CHALLENGE_EXPIRED)];
            }
            if (!hash_equals($state->nonce, $nonce)) {
                return [$state, VerificationResult::fail(VerificationResult::NONCE_MISMATCH)];
            }
            $material = $this->materials->find($challengeId);
            if ($material === null) {
                return [null, VerificationResult::fail(VerificationResult::CHALLENGE_NOT_FOUND)];
            }

            $candidateHash = $this->hasher->make($challengeId, $nonce, $orderedTileIds);
            if (hash_equals($material->expectedHash, $candidateHash)) {
                return [$state->withConsumed(ChallengeState::REASON_VERIFIED), VerificationResult::ok(['verified' => true])];
            }

            $attempts = $state->attempts + 1;
            if ($attempts >= $this->config->maxAttempts) {
                return [$state->withAttempts($attempts)->withConsumed(ChallengeState::REASON_ATTEMPTS), VerificationResult::fail(VerificationResult::TOO_MANY_ATTEMPTS, ['attemptsRemaining' => 0])];
            }

            return [$state->withAttempts($attempts), VerificationResult::fail(VerificationResult::CAPTCHA_WRONG_ORDER, ['attemptsRemaining' => $this->config->maxAttempts - $attempts])];
        });
    }
}
