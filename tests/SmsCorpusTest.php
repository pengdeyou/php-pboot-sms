<?php

declare(strict_types=1);

namespace PbootSms\Tests;

use PHPUnit\Framework\TestCase;
use PbootSms\Code;
use PbootSms\CodeInfo;
use PbootSms\Provider;
use PbootSms\Request;
use PbootSms\SmsError;
use PbootSms\SmsMemory;
use function PbootSms\codeCacheKey;
use function PbootSms\generateCode;
use function PbootSms\isRetryable;
use function PbootSms\mapVendorCode;
use function PbootSms\maskPhone;
use function PbootSms\validateCodeRequest;
use function PbootSms\validatePhone;
use function PbootSms\validateRequest;

/**
 * 短信语料对照 ✓（S01~S20 ✓）。
 *
 * 与 Go / Python / Java / Rust 跑**同一份语料** ✓ ——
 * 同一输入 → 同一状态码 ✓ 同一验证码字符集 ✓ 同一缓存键 ✓。
 */
final class SmsCorpusTest extends TestCase
{
    private const CORPUS_PATH = __DIR__ . '/../testdata/sms_corpus.json';
    private const PHONE = '13800138000';
    private const SCENE = 'login';

    /** @return array<string, mixed> */
    private function corpus(): array
    {
        $raw = file_get_contents(self::CORPUS_PATH);
        self::assertNotFalse($raw, '读不到语料 ✓');

        return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testCorpusPhone(): void
    {
        foreach ($this->corpus()['phone_cases'] as $item) {
            self::assertSame($item['expect_valid'], validatePhone($item['phone']), $item['id']);
        }
    }

    public function testCorpusParam(): void
    {
        foreach ($this->corpus()['param_cases'] as $item) {
            $code = validateRequest(new Request(
                $item['template_id'],
                $item['sign_name'],
                $item['params'] ?? [],
                [self::PHONE],
                $item['scene'] ?? '',
            ));
            if (!empty($item['expect_code'])) {
                self::assertSame($item['expect_code'], $code, $item['id']);
            }
        }
    }

    public function testCorpusCodeRequest(): void
    {
        foreach ($this->corpus()['code_request_cases'] ?? [] as $item) {
            $code = validateCodeRequest($item['phone'] ?? self::PHONE, '', $item['length'] ?? 0, 0);
            self::assertSame($item['expect_code'], $code, $item['id']);
        }
    }

    public function testCorpusCodeGen(): void
    {
        foreach ($this->corpus()['code_gen_cases'] as $item) {
            if (!empty($item['expect_code'])) {
                try {
                    generateCode($item['length']);
                    self::fail('应报错 ✓');
                } catch (SmsError $error) {
                    self::assertSame($item['expect_code'], $error->status, $item['id']);
                }
                continue;
            }
            $value = generateCode($item['length']);
            if (!empty($item['expect_length'])) {
                self::assertSame($item['expect_length'], strlen($value), $item['id']);
            }
            if (!empty($item['expect_charset'])) {
                foreach (str_split($value) as $char) {
                    self::assertStringContainsString($char, $item['expect_charset'], $item['id']);
                }
            }
        }
    }

    public function testCorpusCodeKey(): void
    {
        foreach ($this->corpus()['code_key_cases'] as $item) {
            self::assertSame($item['expect_key'], codeCacheKey($item['scene'], $item['phone']), $item['id']);
        }
    }

    public function testCorpusVerify(): void
    {
        foreach ($this->corpus()['verify_cases'] as $item) {
            $provider = new SmsMemory();
            $now = 1800000000.0;
            $provider->setClock(static fn (): float => $now);

            switch ($item['action']) {
                case 'verify_correct':
                    $info = $provider->sendCode(self::PHONE, self::SCENE);
                    $result = $provider->verifyCode(self::PHONE, self::SCENE, $info->code);
                    self::assertSame($item['expect_code'], $result->code, $item['id']);
                    // S11：成功 → **一次性消费** ✓
                    $again = $provider->verifyCode(self::PHONE, self::SCENE, $info->code);
                    self::assertSame(Code::CODE_NOT_FOUND, $again->code, $item['id']);
                    break;
                case 'verify_wrong':
                case 'verify_wrong_length':
                    $provider->sendCode(self::PHONE, self::SCENE);
                    $guess = $item['action'] === 'verify_wrong' ? '000000' : '00';
                    $result = $provider->verifyCode(self::PHONE, self::SCENE, $guess);
                    self::assertSame($item['expect_code'], $result->code, $item['id']);
                    break;
                case 'verify_wrong_repeat':
                    $provider->sendCode(self::PHONE, self::SCENE);
                    $attempts = $item['attempts'] ?? 1;
                    $result = null;
                    for ($index = 0; $index < $attempts; $index++) {
                        $result = $provider->verifyCode(self::PHONE, self::SCENE, '000000');
                    }
                    self::assertNotNull($result);
                    self::assertSame($item['expect_code'], $result->code, $item['id']);
                    break;
                case 'verify_expired':
                    $provider->sendCode(self::PHONE, self::SCENE, 0, 1);
                    $expired = $now + 2;
                    $provider->setClock(static fn (): float => $expired);
                    $result = $provider->verifyCode(self::PHONE, self::SCENE, '234567');
                    self::assertSame($item['expect_code'], $result->code, $item['id']);
                    break;
                case 'verify_absent':
                    $result = $provider->verifyCode(self::PHONE, self::SCENE, '234567');
                    self::assertSame($item['expect_code'], $result->code, $item['id']);
                    break;
                case 'verify_other_scene':
                    $provider->sendCode(self::PHONE, self::SCENE);
                    $result = $provider->verifyCode(self::PHONE, 'reset', '234567');
                    self::assertSame($item['expect_code'], $result->code, $item['id']);
                    break;
                case 'resend_immediately':
                    $provider->sendCode(self::PHONE, self::SCENE);
                    try {
                        $provider->sendCode(self::PHONE, self::SCENE);
                        self::fail('应触发冷却 ✓');
                    } catch (SmsError $error) {
                        self::assertSame($item['expect_code'], $error->status, $item['id']);
                    }
                    break;
                default:
                    self::fail('未知动作 ' . $item['action']);
            }
        }
    }

    public function testCorpusBatch(): void
    {
        foreach ($this->corpus()['batch_cases'] as $item) {
            $provider = new SmsMemory();
            $sent = [];
            $provider->sendFunc = static function (Request $req) use (&$sent, $item): array {
                foreach ($req->phones as $phone) {
                    $sent[] = $phone;
                }

                return $item['fail_phones'] ?? [];
            };
            $result = $provider->send(new Request(
                'SMS_1',
                'acme',
                ['code' => '123456'],
                $item['phones'],
            ));
            if (!empty($item['expect_code'])) {
                self::assertSame($item['expect_code'], $result->code, $item['id']);
            }
            if (!empty($item['expect_sent_count'])) {
                self::assertCount($item['expect_sent_count'], $sent, $item['id']);
            }
            if (isset($item['expect_failed_count'])) {
                self::assertCount($item['expect_failed_count'], $result->failedPhones, $item['id']);
            }
            if (!empty($item['expect_success'])) {
                self::assertTrue($result->success, $item['id']);
            }
        }
    }

    public function testCorpusStatus(): void
    {
        foreach ($this->corpus()['status_cases'] as $item) {
            if (!empty($item['vendor'])) {
                self::assertSame($item['expect'], mapVendorCode($item['vendor']), $item['id']);
            }
            if (!empty($item['code'])) {
                self::assertSame($item['expect_retryable'], isRetryable($item['code']), $item['id']);
            }
        }
    }

    public function testCorpusCodeSet(): void
    {
        $item = $this->corpus()['code_set_case'];
        $known = [
            Code::OK,
            Code::INVALID_PARAM,
            Code::INVALID_PHONE,
            Code::INVALID_TEMPLATE,
            Code::THROTTLED,
            Code::QUOTA_EXCEEDED,
            Code::INVALID_CREDENTIALS,
            Code::UNAVAILABLE,
            Code::INTERNAL,
            Code::CODE_INVALID,
            Code::CODE_EXPIRED,
            Code::CODE_LOCKED,
            Code::CODE_NOT_FOUND,
            Code::CODE_COOLDOWN,
        ];
        foreach ($item['expect_codes'] as $code) {
            self::assertContains($code, $known, '实现缺少统一状态码 ' . $code);
        }
    }

    public function testCorpusDefaults(): void
    {
        $item = $this->corpus()['defaults_case'];
        $provider = new SmsMemory();
        foreach ($item['expect_methods'] as $name) {
            // 各语言命名风格不同 ✓ → **去下划线 + 忽略大小写**比较 ✓
            $want = strtolower(str_replace('_', '', $name));
            $found = false;
            foreach (get_class_methods($provider) as $method) {
                if (strtolower(str_replace('_', '', $method)) === $want) {
                    $found = true;
                    break;
                }
            }
            self::assertTrue($found, '内存实现缺少方法 ' . $name);
        }
        self::assertInstanceOf(Provider::class, $provider);
        self::assertSame(\PbootSms\DEFAULT_CODE_LENGTH, $item['default_code_length']);
        self::assertSame(\PbootSms\DEFAULT_CODE_TTL, $item['default_code_ttl_seconds']);
        self::assertSame(\PbootSms\DEFAULT_MAX_ATTEMPTS, $item['default_max_attempts']);
        self::assertSame(\PbootSms\DEFAULT_RESEND_COOLDOWN, $item['default_resend_cooldown_seconds']);
        self::assertSame(\PbootSms\CODE_CHARSET, $item['default_code_charset']);
        self::assertSame(\PbootSms\DEFAULT_MAX_PHONES, $item['default_max_phones']);
        self::assertSame(\PbootSms\DEFAULT_MAX_PARAMS, $item['default_max_params']);
        self::assertSame($item['expect_masked_phone'], maskPhone('13800138000'));
    }

    public function testCorpusCoversAllEntries(): void
    {
        $file = $this->corpus();
        $covered = [];
        foreach (
            [
                'phone_cases',
                'param_cases',
                'code_gen_cases',
                'code_key_cases',
                'verify_cases',
                'batch_cases',
                'status_cases',
                'code_request_cases',
            ] as $section
        ) {
            foreach ($file[$section] ?? [] as $entry) {
                foreach (explode(',', (string) ($entry['covers'] ?? '')) as $ident) {
                    $ident = trim($ident);
                    if ($ident !== '') {
                        $covered[$ident] = true;
                    }
                }
            }
        }
        foreach (explode(',', (string) ($file['code_set_case']['covers'] ?? '')) as $ident) {
            $ident = trim($ident);
            if ($ident !== '') {
                $covered[$ident] = true;
            }
        }
        foreach (explode(',', (string) ($file['defaults_case']['covers'] ?? '')) as $ident) {
            $ident = trim($ident);
            if ($ident !== '') {
                $covered[$ident] = true;
            }
        }
        for ($index = 1; $index <= 20; $index++) {
            $ident = sprintf('S%02d', $index);
            self::assertArrayHasKey($ident, $covered, '语料没覆盖 ' . $ident);
        }
    }
}
