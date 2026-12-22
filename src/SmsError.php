<?php

declare(strict_types=1);

namespace PbootSms;

/**
 * 短信错误 ✓（S04 ✓）。
 */
class SmsError extends \RuntimeException
{
    public function __construct(
        public readonly string $status,
        string $message,
        public readonly string $requestId = '',
    ) {
        parent::__construct($message);
    }

    public function __toString(): string
    {
        return sprintf('sms: %s: %s', $this->status, $this->getMessage());
    }
}
