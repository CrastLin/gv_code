<?php

declare(strict_types=1);

namespace Crastlin\GvCode;

/** 一次性挑战状态的存储抽象；实现必须保证 claim 原子、update 串行。 */
interface ChallengeStore
{
    /** 仅当该 challengeId 尚无状态时写入并返回 true。 */
    public function claim(ChallengeState $state): bool;

    public function find(string $challengeId): ?ChallengeState;

    /**
     * 在锁内读取状态并交给 $mutator 判定。
     *
     * @param callable(?ChallengeState): array{0: ?ChallengeState, 1: mixed} $mutator
     *                                   第 0 项为新状态（null 表示不写入），第 1 项为判定结果
     * @return mixed $mutator 返回的第 1 项
     */
    public function update(string $challengeId, callable $mutator): mixed;
}
