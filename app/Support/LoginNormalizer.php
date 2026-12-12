<?php

namespace App\Support;

class LoginNormalizer
{
    public function normalize(string $raw): string
    {
        $trimmed = trim($raw);

        if ($trimmed === '') {
            return '';
        }

        if (str_contains($trimmed, '@')) {
            return mb_strtolower($trimmed);
        }

        $cleaned = preg_replace('/[\s.\-()]+/', '', $trimmed) ?? $trimmed;

        $national = match (true) {
            str_starts_with($cleaned, '+229') => substr($cleaned, 4),
            str_starts_with($cleaned, '00229') => substr($cleaned, 5),
            str_starts_with($cleaned, '229') && in_array(strlen($cleaned), [11, 13], true) => substr($cleaned, 3),
            default => $cleaned,
        };

        if (preg_match('/^\d{10}$/', $national) === 1) {
            return '+229'.$national;
        }

        if (preg_match('/^\d{8}$/', $national) === 1) {
            return '+22901'.$national;
        }

        return mb_strtolower($trimmed);
    }
}
