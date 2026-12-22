<?php

declare(strict_types=1);

namespace PbootSms;

/**
 * 统一状态码 ✓（S04 ✓）。
 *
 * 业务层只看这套码 ✓ —— 厂商码**必须先映射** ✓（S19 ✓）。
 */
final class Code
{
    public const OK = 'OK';
    public const INVALID_PARAM = 'INVALID_PARAM';
    public const INVALID_PHONE = 'INVALID_PHONE';
    public const INVALID_TEMPLATE = 'INVALID_TEMPLATE';
    public const THROTTLED = 'THROTTLED';
    public const QUOTA_EXCEEDED = 'QUOTA_EXCEEDED';
    public const INVALID_CREDENTIALS = 'INVALID_CREDENTIALS';
    public const UNAVAILABLE = 'UNAVAILABLE';
    public const INTERNAL = 'INTERNAL';
    public const CODE_INVALID = 'CODE_INVALID';
    public const CODE_EXPIRED = 'CODE_EXPIRED';
    public const CODE_LOCKED = 'CODE_LOCKED';
    public const CODE_NOT_FOUND = 'CODE_NOT_FOUND';
    public const CODE_COOLDOWN = 'CODE_COOLDOWN';
}
