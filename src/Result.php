<?php

declare(strict_types=1);

namespace PbootSms;

/**
 * 统一发送结果 ✓（S03 ✓）。
 */
final class Result
{
    /**
     * @param string[] $failedPhones
     */
    public function __construct(
        public readonly bool $success = false,
        public readonly string $code = Code::INTERNAL,
        public readonly string $message = '',
        public readonly string $requestId = '',
        public readonly array $failedPhones = [],
    ) {
    }
}
