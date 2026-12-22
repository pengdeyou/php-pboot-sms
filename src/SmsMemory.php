<?php

declare(strict_types=1);

namespace PbootSms;

/**
 * 内存 provider ✓（S01 ✓ —— 开发与测试用 ✓ 不连真实网关 ✓）。
 */
final class SmsMemory implements Provider
{
    /** @var array<string, array{code: string, attempts: int, expireAt: float, sentAt: float}> */
    private array $codes = [];

    private int $seq = 0;

    /** @var callable(): float */
    private $clock;

    /** 最大错误次数 ✓（S12 ✓ —— 0 取默认 ✓）。 */
    public int $maxAttempts = DEFAULT_MAX_ATTEMPTS;

    /** 重发冷却（秒 ✓）✓（S13 ✓ —— 0 取默认 ✓）。 */
    public int $cooldown = DEFAULT_RESEND_COOLDOWN;

    /** 实际发送钩子 ✓ —— 供测试模拟部分失败 ✓（S18 ✓）。 */
    /** @var callable(Request): string[]|null */
    public $sendFunc = null;

    public function __construct()
    {
        $this->clock = static fn (): float => microtime(true);
    }

    /** 替换时间源 ✓ —— 供测试固定时间 ✓。 */
    public function setClock(callable $clock): void
    {
        $this->clock = $clock;
    }

    public function send(Request $req): Result
    {
        $code = validateRequest($req);
        if ($code !== Code::OK) {
            return new Result(false, $code, '请求参数不合法');
        }
        // S07：去重后发送 ✓（保持首次出现顺序 ✓）
        $phones = normalizePhones($req->phones);
        $req = new Request($req->templateId, $req->signName, $req->params, $phones, $req->scene);
        $failed = [];
        if ($this->sendFunc !== null) {
            $failed = ($this->sendFunc)($req) ?: [];
        }
        $this->seq++;
        $requestId = 'mem-' . $this->seq;
        if (count($failed) > 0) {
            // S18：统一码取**第一个失败原因** ✓
            return new Result(false, Code::UNAVAILABLE, '部分号码发送失败', $requestId, $failed);
        }

        return new Result(true, Code::OK, '发送成功', $requestId, []);
    }

    public function sendCode(string $phone, string $scene, int $length = 0, int $ttl = 0): CodeInfo
    {
        $code = validateCodeRequest($phone, $scene, $length, $ttl);
        if ($code !== Code::OK) {
            throw new SmsError($code, '验证码请求参数不合法');
        }
        if ($length === 0) {
            $length = DEFAULT_CODE_LENGTH;
        }
        if ($ttl === 0) {
            $ttl = DEFAULT_CODE_TTL;
        }
        $value = generateCode($length);
        $key = codeCacheKey($scene, $phone);
        $now = ($this->clock)();

        $existing = $this->codes[$key] ?? null;
        if ($existing !== null && $this->cooldown > 0 && ($now - $existing['sentAt']) < $this->cooldown) {
            // S13：冷却期内 → CODE_COOLDOWN ✓ **不重新生成** ✓
            throw new SmsError(Code::CODE_COOLDOWN, '重发冷却中');
        }
        // S12：重发 → **计数重置** ✓
        $this->codes[$key] = [
            'code' => $value,
            'attempts' => 0,
            'expireAt' => $now + $ttl,
            'sentAt' => $now,
        ];

        return new CodeInfo($scene, $phone, $value, $ttl, (int) ($now + $ttl));
    }

    public function verifyCode(string $phone, string $scene, string $code): Result
    {
        if (!validatePhone($phone)) {
            return new Result(false, Code::INVALID_PHONE, '手机号非法');
        }
        if ($scene === '') {
            return new Result(false, Code::INVALID_PARAM, '场景不能为空');
        }
        $key = codeCacheKey($scene, $phone);
        $now = ($this->clock)();
        $entry = $this->codes[$key] ?? null;
        if ($entry === null) {
            // S15：缓存里没有 → CODE_NOT_FOUND ✓（**不是** CODE_INVALID ✓）
            return new Result(false, Code::CODE_NOT_FOUND, '验证码不存在');
        }
        if ($now > $entry['expireAt']) {
            // S11/S15：过期 → 顺手清掉 ✓
            unset($this->codes[$key]);

            return new Result(false, Code::CODE_EXPIRED, '验证码已过期');
        }
        if (!constantTimeEqual($entry['code'], $code)) {
            // S11：失败 → **保留** ✓ 还能继续试 ✓
            $entry['attempts']++;
            $limit = $this->maxAttempts > 0 ? $this->maxAttempts : DEFAULT_MAX_ATTEMPTS;
            if ($entry['attempts'] >= $limit) {
                // S12：超限 → 锁定并删除 ✓
                unset($this->codes[$key]);

                return new Result(false, Code::CODE_LOCKED, '错误次数超限');
            }
            $this->codes[$key] = $entry;

            return new Result(false, Code::CODE_INVALID, '验证码不匹配');
        }
        // S11：成功 → **立即删除** ✓（一次性 ✓）
        unset($this->codes[$key]);

        return new Result(true, Code::OK, '发送成功');
    }
}
