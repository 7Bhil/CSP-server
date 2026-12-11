<?php

namespace Tests\Unit;

use App\Support\LoginNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LoginNormalizerTest extends TestCase
{
    #[DataProvider('loginProvider')]
    public function test_normalizes_email_and_benin_phone_numbers(string $input, string $expected): void
    {
        $normalizer = new LoginNormalizer;

        $this->assertSame($expected, $normalizer->normalize($input));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function loginProvider(): array
    {
        return [
            'email with spaces and uppercase' => ['  Jean.Dupont@Example.COM ', 'jean.dupont@example.com'],
            '10-digit local phone with spaces' => ['01 97 00 00 00', '+2290197000000'],
            '10-digit with +229 and dashes' => ['+229 01-97-00-00-00', '+2290197000000'],
            '10-digit with 00229' => ['00229 0197000000', '+2290197000000'],
            '10-digit with 229' => ['2290197000000', '+2290197000000'],
            'legacy 8-digit local phone' => ['97 00 00 00', '+2290197000000'],
            'legacy 8-digit with +229' => ['+229 97 00 00 00', '+2290197000000'],
            'legacy 8-digit with 00229' => ['0022997000000', '+2290197000000'],
            'legacy 8-digit with 229' => ['22997000000', '+2290197000000'],
            'invalid phone length fallback' => ['  12345 ', '12345'],
            'arbitrary string fallback' => ['  NotAnEmailOrPhone ', 'notanemailorphone'],
            'empty string' => ['   ', ''],
        ];
    }
}
