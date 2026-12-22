<?php

declare(strict_types=1);

namespace PbootSms;

/**
 * 统一发送请求 ✓（S02 ✓）。
 */
final class Request
{
    /**
     * @param array<string, string> $params
     * @param string[]              $phones
     */
    public function __construct(
        public readonly string $templateId = '',
        public readonly string $signName = '',
        public readonly array $params = [],
        public readonly array $phones = [],
        public readonly string $scene = '',
    ) {
    }
}
