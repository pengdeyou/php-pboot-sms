<?php

declare(strict_types=1);

namespace PbootSms;

/**
 * 验证码模型 ✓（S01 ✓）。
 */
final class CodeInfo
{
    public function __construct(
        public readonly string $scene = '',
        public readonly string $phone = '',
        public readonly string $code = '',
        public readonly int $ttl = 0,
        public readonly int $expiresAt = 0,
    ) {
    }
}
