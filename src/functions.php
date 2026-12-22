<?php

declare(strict_types=1);

namespace PbootSms;

/**
 * 短信的校验、生成与状态映射 ✓（S04~S20 ✓）。
 *
 * 设计意图 ✓：**验证码语义是短信里最容易漂移、也最影响安全的部分** ✓ ——
 * 缓存键 ✓ 一次性消费 ✓ 错误次数 ✓ 冷却 ✓ 比对方式 ✓ 全部跨语言统一 ✓。
 */

/** 默认验证码长度 ✓（S08 ✓）。 */
const DEFAULT_CODE_LENGTH = 6;
/** 验证码**最短长度** ✓（S08 ✓）。 */
const MIN_CODE_LENGTH = 4;
/** 验证码**最长长度** ✓（S08 ✓）。 */
const MAX_CODE_LENGTH = 8;
/** 默认有效期（秒 ✓）✓（S10 ✓）。 */
const DEFAULT_CODE_TTL = 300;
/** 默认最大错误次数 ✓（S12 ✓）。 */
const DEFAULT_MAX_ATTEMPTS = 5;
/** 默认重发冷却（秒 ✓）✓（S13 ✓）。 */
const DEFAULT_RESEND_COOLDOWN = 60;
/** 单次发送号码上限 ✓（S07 ✓）。 */
const DEFAULT_MAX_PHONES = 100;
/** 模板参数个数上限 ✓（S06 ✓）。 */
const DEFAULT_MAX_PARAMS = 10;
/** 验证码字符集 ✓（S08 ✓ —— 数字 ✓ 去掉易混的 `0` `1` ✓）。 */
const CODE_CHARSET = '23456789';
/** 验证码缓存键前缀 ✓（S09 ✓）。 */
const CODE_KEY_PREFIX = 'sms:code';

/**
 * 厂商码 → 统一码 ✓（S19 ✓）—— key 用**小写**匹配 ✓。
 */
const VENDOR_CODE_MAP = [
    'ok' => Code::OK,
    'success' => Code::OK,
    'delivered' => Code::OK,
    'invalidparameter' => Code::INVALID_PARAM,
    'invalidparameters' => Code::INVALID_PARAM,
    'invalidparam' => Code::INVALID_PARAM,
    'invalidrequest' => Code::INVALID_PARAM,
    'malformedparameter' => Code::INVALID_PARAM,
    'templatenotfound' => Code::INVALID_TEMPLATE,
    'templatemiss' => Code::INVALID_TEMPLATE,
    'templateisnotexist' => Code::INVALID_TEMPLATE,
    'isv.sms_template_illegal' => Code::INVALID_TEMPLATE,
    'limitexceeded' => Code::THROTTLED,
    'isv.business_limit_control' => Code::THROTTLED,
    'islocked' => Code::THROTTLED,
    'too frequent' => Code::THROTTLED,
    'isv.out_of_service' => Code::QUOTA_EXCEEDED,
    'outofservice' => Code::QUOTA_EXCEEDED,
    'balanceisnotenough' => Code::QUOTA_EXCEEDED,
    'isv.sms_signature_illegal' => Code::INVALID_CREDENTIALS,
    'isv.sms_template_illegal_2' => Code::INVALID_CREDENTIALS,
    'signatureincorrect' => Code::INVALID_CREDENTIALS,
    'unauthorized' => Code::INVALID_CREDENTIALS,
    // 网络类 ✓（**不归 INTERNAL** ✓）
    'networkerror' => Code::UNAVAILABLE,
    'networktimeout' => Code::UNAVAILABLE,
    'timeout' => Code::UNAVAILABLE,
    'serviceunavailable' => Code::UNAVAILABLE,
    'internalerror' => Code::UNAVAILABLE,
    '500' => Code::UNAVAILABLE,
    '502' => Code::UNAVAILABLE,
    '503' => Code::UNAVAILABLE,
    '504' => Code::UNAVAILABLE,
];

/**
 * 校验手机号 ✓（S05 ✓）。
 *
 * 中国大陆 ✓：`1` 开头 + 第二位 `3~9` + 9 位数字 ✓；
 * 国际（E.164 ✓）：`+` 开头 + ≤ 15 位数字 ✓。
 */
function validatePhone(string $phone): bool
{
    if ($phone === '') {
        return false;
    }
    if (str_starts_with($phone, '+')) {
        $digits = substr($phone, 1);
        if ($digits === '' || strlen($digits) > 15) {
            return false;
        }

        return preg_match('/^[0-9]+$/', $digits) === 1;
    }
    if (strlen($phone) !== 11) {
        return false;
    }
    if ($phone[0] !== '1' || $phone[1] < '3' || $phone[1] > '9') {
        return false;
    }

    return preg_match('/^[0-9]{11}$/', $phone) === 1;
}

/**
 * 校验发送请求 ✓（S06/S07 ✓）。
 *
 * 合法 → `OK` ✓；不合法 → 统一错误码 ✓。
 */
function validateRequest(Request $req): string
{
    if ($req->templateId === '') {
        return Code::INVALID_PARAM;
    }
    if ($req->signName === '') {
        return Code::INVALID_PARAM;
    }
    if (count($req->params) > DEFAULT_MAX_PARAMS) {
        return Code::INVALID_PARAM;
    }
    foreach ($req->params as $key => $value) {
        if ($key === '' || $value === '') {
            return Code::INVALID_PARAM;
        }
    }
    if (count($req->phones) === 0) {
        return Code::INVALID_PARAM;
    }
    if (count($req->phones) > DEFAULT_MAX_PHONES) {
        return Code::INVALID_PARAM;
    }
    // 列表内**有非法号码 → 整批拒绝** ✓（S07 ✓ 不部分发送 ✓）
    foreach ($req->phones as $phone) {
        if (!validatePhone($phone)) {
            return Code::INVALID_PHONE;
        }
    }

    return Code::OK;
}

/**
 * 校验验证码发送请求 ✓（S08/S16 ✓）。
 */
function validateCodeRequest(string $phone, string $scene, int $length, int $ttl): string
{
    if (!validatePhone($phone)) {
        return Code::INVALID_PHONE;
    }
    if ($scene === '') {
        return Code::INVALID_PARAM;
    }
    if ($length < 0 || $length > MAX_CODE_LENGTH) {
        return Code::INVALID_PARAM;
    }
    if ($length > 0 && $length < MIN_CODE_LENGTH) {
        return Code::INVALID_PARAM;
    }
    if ($ttl < 0) {
        return Code::INVALID_PARAM;
    }

    return Code::OK;
}

/**
 * 生成验证码**缓存键** ✓（S09 ✓）。
 *
 * 形态 ✓：`sms:code:{scene}:{phone}` ✓ —— 段间用 `:` ✓
 * **原样拼接** ✓（不编码 ✓ 不转义 ✓）phone 用**原始号码** ✓。
 */
function codeCacheKey(string $scene, string $phone): string
{
    return CODE_KEY_PREFIX . ':' . $scene . ':' . $phone;
}

/**
 * 生成验证码 ✓（S08 ✓）。
 *
 * 默认 **6 位** ✓ · 字符集 `23456789` ✓ · **密码学安全随机源** ✓。
 */
function generateCode(int $length): string
{
    if ($length < 0 || $length > MAX_CODE_LENGTH) {
        throw new SmsError(Code::INVALID_PARAM, '验证码长度越界');
    }
    if ($length === 0) {
        $length = DEFAULT_CODE_LENGTH;
    }
    if ($length < MIN_CODE_LENGTH) {
        throw new SmsError(Code::INVALID_PARAM, '验证码长度越界');
    }
    $charset = CODE_CHARSET;
    $max = strlen($charset) - 1;
    $out = '';
    for ($index = 0; $index < $length; $index++) {
        $out .= $charset[random_int(0, $max)];
    }

    return $out;
}

/**
 * **常量时间**比较 ✓（S14 ✓ —— 防时序攻击 ✓ 不能用短路比较 ✓）。
 */
function constantTimeEqual(string $left, string $right): bool
{
    return hash_equals($left, $right);
}

/**
 * 把厂商码**映射**成统一码 ✓（S19 ✓）—— 未知 → INTERNAL ✓。
 */
function mapVendorCode(string $vendorCode): string
{
    if ($vendorCode === '') {
        return Code::INTERNAL;
    }

    return VENDOR_CODE_MAP[strtolower(trim($vendorCode))] ?? Code::INTERNAL;
}

/**
 * 判断该状态**能否重试** ✓（S20 ✓）。
 *
 * THROTTLED / UNAVAILABLE → **可重试** ✓；
 * QUOTA_EXCEEDED → **不可重试** ✓（要等额度恢复 ✓）；
 * INVALID_* / CODE_* → **不可重试** ✓；INTERNAL → **不可重试** ✓。
 */
function isRetryable(string $code): bool
{
    return $code === Code::THROTTLED || $code === Code::UNAVAILABLE;
}

/**
 * 去重并保序 ✓（S07 ✓ —— 保持**首次出现顺序** ✓）。
 *
 * @param string[] $phones
 * @return string[]
 */
function normalizePhones(array $phones): array
{
    $out = [];
    foreach ($phones as $phone) {
        if (!in_array($phone, $out, true)) {
            $out[] = $phone;
        }
    }

    return $out;
}

/**
 * 对手机号**脱敏** ✓（S03 ✓ —— 中间四位打码 ✓）。
 */
function maskPhone(string $phone): string
{
    if (strlen($phone) < 7) {
        return $phone;
    }

    return substr($phone, 0, 3) . '****' . substr($phone, -4);
}
