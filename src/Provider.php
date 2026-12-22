<?php

declare(strict_types=1);

namespace PbootSms;

/**
 * 短信抽象接口 ✓（S01 ✓）。
 *
 * 每个实现都要有 provider ✓ —— 行为差异**必须被抹平** ✓（S01 ✓）。
 */
interface Provider
{
    /** 发短信 ✓ —— 单号 / 批量 ✓（S07/S18 ✓）。 */
    public function send(Request $req): Result;

    /** 发验证码 ✓（S08/S09/S10/S13 ✓）。 */
    public function sendCode(string $phone, string $scene, int $length = 0, int $ttl = 0): CodeInfo;

    /** 校验验证码 ✓（S11/S12/S14/S15 ✓）。 */
    public function verifyCode(string $phone, string $scene, string $code): Result;
}
