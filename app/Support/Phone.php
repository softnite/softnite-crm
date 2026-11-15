<?php

namespace App\Support;

/**
 * Indian mobile numbers: clean them, check them, and hide them from agents.
 *
 *   Phone::clean('+91 98765-43210')  → '9876543210'
 *   Phone::isValid('9876543210')     → true   (10 digits, starts with 6, 7, 8 or 9)
 *   Phone::mask('9876543210')        → '98XXXXX210'
 *
 *   Phone::maskEmail('ravi@gmail.com') → 'ra**@gmail.com'
 */
class Phone
{
    public static function clean(?string $raw): string
    {
        $digits = preg_replace('/\D/', '', (string) $raw);

        // Remove the country code or a leading zero: 919876543210 / 09876543210 → 9876543210
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }

    public static function isValid(string $phone): bool
    {
        return (bool) preg_match('/^[6-9]\d{9}$/', $phone);
    }

    public static function mask(?string $phone): string
    {
        $phone = (string) $phone;
        if (strlen($phone) < 6) {
            return str_repeat('X', strlen($phone));
        }

        return substr($phone, 0, 2).str_repeat('X', strlen($phone) - 5).substr($phone, -3);
    }

    public static function maskEmail(?string $email): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return $email ? '****' : null;
        }
        [$name, $domain] = explode('@', $email, 2);

        return substr($name, 0, 2).str_repeat('*', max(2, strlen($name) - 2)).'@'.$domain;
    }
}
